<?php

namespace App\Services;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Models\Area;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentDocumentItem;
use App\Models\ConsignmentPayment;
use App\Models\Outlet;
use App\Support\ReportScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lap. Piutang & Lap. Konsinyasi (Export Laporan master). Hanya dokumen & pembayaran TERVALIDASI.
 * Modul Kasir belum ada, jadi piutang saat ini = konsinyasi (lapor terjual − pembayaran).
 *
 * - Piutang "ringkasan": saldo per outlet saat ini (ConsignmentService::receivablesQuery), filter area
 *   (area outlet) & outlet; default hanya sisa > 0. Umur piutang = hari sejak lapor terjual tertua
 *   yang belum tertutup pembayaran (FIFO: pembayaran menutup lapor terlama dulu).
 * - Piutang "detail": lapor terjual & pembayaran di periode (document_date / paid_at).
 * - Konsinyasi: item dokumen titip/lapor/retur di periode (document_date).
 *
 * Dipakai juga Export Laporan Area (ASM) dengan $scope = area ASM (lihat App\Support\ReportScope).
 */
class ConsignmentReportService
{
    public const RECEIVABLE_KINDS = [
        'ringkasan' => 'Ringkasan per outlet',
        'detail' => 'Detail transaksi',
    ];

    public const INFO_NOTE = 'Piutang berasal dari konsinyasi (dokumen alur: konsinyasi yang belum dibayar menjadi piutang): '
        .'total lapor terjual tervalidasi dikurangi pembayaran konsinyasi tervalidasi (termasuk pelunasan lewat Kasir).';

    public function __construct(private MasterDashboardService $dashboard) {}

    /**
     * @param  array<string, mixed>  $query
     * @param  list<int>|null  $scope  area yang boleh dilihat (null = semua)
     * @return array{period: string, from: \Carbon\Carbon, to: \Carbon\Carbon, dari: string, sampai: string, label: string, area: ?int, area_name: ?string, kind: string, all: bool, outlet: ?int, type: string, scope: ?list<int>, scope_label: ?string}
     */
    public function filters(array $query, ?array $scope = null): array
    {
        $get = fn (string $key) => is_string($query[$key] ?? null) ? trim($query[$key]) : '';
        $areas = $this->areas($scope);
        $period = $this->dashboard->filters($query, $areas) + ReportScope::keys($scope, $areas);

        return $period + [
            'kind' => array_key_exists($get('jenis'), self::RECEIVABLE_KINDS) ? $get('jenis') : 'ringkasan',
            'all' => in_array($get('semua'), ['1', 'on', 'true'], true),
            'outlet' => ctype_digit($get('outlet')) ? (int) $get('outlet') : null,
            'type' => in_array($get('jenis_dokumen'), ConsignmentDocumentType::values(), true) ? $get('jenis_dokumen') : '',
        ];
    }

    // ------------------------------------------------------------------
    // Lap. Piutang
    // ------------------------------------------------------------------

    /**
     * Ringkasan piutang per outlet.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, object{area: ?string, code: string, name: string, billed: int, paid: int, receivable: int, last_paid_at: ?string, age_days: ?int}>
     */
    public function receivableSummary(array $filters): Collection
    {
        $areaIds = ReportScope::areaIds($filters);

        $rows = DB::query()
            ->fromSub(ConsignmentService::receivablesQuery($areaIds), 'r')
            ->join('outlets as o', 'o.id', '=', 'r.outlet_id')
            ->leftJoin('areas as a', 'a.id', '=', 'o.area_id')
            ->when($filters['outlet'] !== null, fn ($q) => $q->where('r.outlet_id', $filters['outlet']))
            ->when(! $filters['all'], fn ($q) => $q->where('r.receivable', '>', 0))
            ->select('r.outlet_id', 'r.billed', 'r.paid', 'r.receivable', 'r.last_paid_at', 'o.code', 'o.name', 'a.name as area')
            ->orderBy('a.name')
            ->orderBy('o.name')
            ->get();

        $oldest = $this->oldestOpenLapor($rows);
        $today = CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->startOfDay();

        return $rows->map(fn ($r) => (object) [
            'area' => $r->area,
            'code' => $r->code,
            'name' => $r->name,
            'billed' => (int) $r->billed,
            'paid' => (int) $r->paid,
            'receivable' => (int) $r->receivable,
            'last_paid_at' => $r->last_paid_at ? substr((string) $r->last_paid_at, 0, 10) : null,
            'age_days' => isset($oldest[$r->outlet_id])
                ? (int) CarbonImmutable::parse($oldest[$r->outlet_id], ConsignmentDocument::TIMEZONE)->diffInDays($today)
                : null,
        ]);
    }

    /**
     * Tanggal lapor terjual tertua yang belum tertutup, per outlet (FIFO). Satu query untuk semua outlet.
     *
     * @param  Collection<int, object>  $rows  hasil saldo (outlet_id, paid, receivable)
     * @return array<int, string> [outlet_id => Y-m-d]
     */
    private function oldestOpenLapor(Collection $rows): array
    {
        $open = $rows->filter(fn ($r) => (int) $r->receivable > 0);
        if ($open->isEmpty()) {
            return [];
        }

        $paid = $open->mapWithKeys(fn ($r) => [(int) $r->outlet_id => (int) $r->paid]);
        $covered = [];
        $result = [];

        ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)->validated()
            ->whereIn('outlet_id', $paid->keys()->all())
            ->orderBy('document_date')->orderBy('id')
            ->toBase()
            ->get(['outlet_id', 'document_date', 'total'])
            ->each(function ($d) use ($paid, &$covered, &$result) {
                $id = (int) $d->outlet_id;
                if (isset($result[$id])) {
                    return;
                }
                $covered[$id] = ($covered[$id] ?? 0) + (int) $d->total;
                if ($covered[$id] > $paid[$id]) {
                    $result[$id] = substr((string) $d->document_date, 0, 10);
                }
            });

        return $result;
    }

    /**
     * Detail transaksi piutang di periode: lapor terjual (tagihan) & pembayaran, urut tanggal.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, object{date: string, number: string, type: string, area: ?string, outlet_code: ?string, outlet_name: ?string, amount: int, creator: ?string, status: string}>
     */
    public function receivableDetail(array $filters): Collection
    {
        [$from, $to] = [$filters['from']->toDateString(), $filters['to']->toDateString()];
        $with = ['area:id,name', 'outlet:id,code,name,deleted_at', 'creator:id,name,deleted_at'];
        $scope = fn (Builder $q) => $q
            ->tap(fn ($w) => ReportScope::apply($w, 'area_id', $filters))
            ->when($filters['outlet'] !== null, fn ($w) => $w->where('outlet_id', $filters['outlet']));

        $documents = ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)->validated()
            ->inPeriod($from, $to)
            ->tap($scope)
            ->with($with)
            ->get()
            ->map(fn (ConsignmentDocument $d) => (object) [
                'date' => $d->document_date->toDateString(),
                'number' => $d->number,
                'type' => $d->type_label,
                'area' => $d->area?->name,
                'outlet_code' => $d->outlet?->code,
                'outlet_name' => $d->outlet?->name,
                'amount' => (int) $d->total,
                'creator' => $d->creator?->name,
                'status' => $d->status_label,
            ]);

        $payments = ConsignmentPayment::query()
            ->validated()
            ->inPeriod($from, $to)
            ->tap($scope)
            ->with($with)
            ->get()
            ->map(fn (ConsignmentPayment $p) => (object) [
                'date' => $p->paid_at->toDateString(),
                'number' => $p->number,
                'type' => 'Pembayaran',
                'area' => $p->area?->name,
                'outlet_code' => $p->outlet?->code,
                'outlet_name' => $p->outlet?->name,
                'amount' => (int) $p->amount,
                'creator' => $p->creator?->name,
                'status' => $p->status_label,
            ]);

        return $documents->concat($payments)
            ->sortBy([['date', 'asc'], ['number', 'asc']])
            ->values();
    }

    /** @param  array<string, mixed>  $filters */
    public function receivableFilename(array $filters): string
    {
        return $filters['kind'] === 'detail'
            ? 'lap-piutang-detail-'.$filters['dari'].'_'.$filters['sampai'].'.xlsx'
            : 'lap-piutang-ringkasan-'.CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->toDateString().'.xlsx';
    }

    /**
     * Baris sheet Info Lap. Piutang.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array{0: string, 1: string}>
     */
    public function receivableInfo(array $filters): array
    {
        // Nama outlet di sheet Info hanya bila outlet ada di area yang boleh dilihat (ASM: area-nya sendiri).
        $outlet = $filters['outlet'] !== null
            ? Outlet::withTrashed()
                ->when(($filters['scope'] ?? null) !== null, fn ($q) => $q->whereIn('area_id', $filters['scope']))
                ->find($filters['outlet'])
            : null;
        $rows = [
            ['Laporan', 'Lap. Piutang · '.self::RECEIVABLE_KINDS[$filters['kind']]],
            ['Sumber', 'Konsinyasi (lapor terjual & pembayaran berstatus tervalidasi)'],
            ['Catatan', self::INFO_NOTE],
        ];

        if ($filters['kind'] === 'detail') {
            $rows[] = ['Periode', MasterDashboardService::rangeLabel($filters['from'], $filters['to'])];
        } else {
            $rows[] = ['Per tanggal', CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->locale('id')->isoFormat('D MMMM YYYY')];
            $rows[] = ['Outlet ditampilkan', $filters['all'] ? 'Semua outlet dengan transaksi piutang' : 'Hanya outlet dengan sisa piutang > 0'];
            $rows[] = ['Umur piutang', 'Hari sejak lapor terjual tertua yang belum tertutup pembayaran'];
        }

        $rows[] = ['Area', ReportScope::areaLabel($filters)];
        $rows[] = ['Outlet', $outlet ? $outlet->name.' ('.$outlet->code.')' : 'Semua outlet'];
        $rows[] = ['Dibuat', CarbonImmutable::now(ConsignmentDocument::TIMEZONE)->format('d/m/Y H:i')];

        return $rows;
    }

    // ------------------------------------------------------------------
    // Lap. Konsinyasi
    // ------------------------------------------------------------------

    /**
     * Item dokumen konsinyasi tervalidasi di periode (document_date).
     *
     * @param  array<string, mixed>  $filters
     */
    public function consignmentItems(array $filters): Builder
    {
        return ConsignmentDocumentItem::query()
            ->join('consignment_documents', 'consignment_documents.id', '=', 'consignment_document_items.document_id')
            ->select('consignment_document_items.*')
            ->where('consignment_documents.status', ConsignmentStatus::Tervalidasi->value)
            ->whereBetween('consignment_documents.document_date', [$filters['from']->toDateString(), $filters['to']->toDateString()])
            ->tap(fn ($q) => ReportScope::apply($q, 'consignment_documents.area_id', $filters))
            ->when($filters['outlet'] !== null, fn ($q) => $q->where('consignment_documents.outlet_id', $filters['outlet']))
            ->when($filters['type'] !== '', fn ($q) => $q->where('consignment_documents.type', $filters['type']))
            ->with([
                'document:id,number,type,status,document_date,area_id,outlet_id,created_by',
                'document.area:id,name',
                'document.outlet:id,code,name,deleted_at',
                'document.creator:id,name,deleted_at',
                'product:id,sku,name,deleted_at',
            ])
            ->orderBy('consignment_documents.document_date')
            ->orderBy('consignment_documents.number')
            ->orderBy('consignment_document_items.id');
    }

    /** @param  array<string, mixed>  $filters */
    public function consignmentFilename(array $filters): string
    {
        return 'lap-konsinyasi-'.($filters['type'] !== '' ? $filters['type'].'-' : '').$filters['dari'].'_'.$filters['sampai'].'.xlsx';
    }

    // ------------------------------------------------------------------
    // Pilihan filter
    // ------------------------------------------------------------------

    /** @param  list<int>|null  $scope  @return Collection<int, Area> */
    public function areas(?array $scope = null): Collection
    {
        return ReportScope::applyScope(Area::query(), 'id', $scope)->orderBy('name')->get(['id', 'name']);
    }

    /** Outlet (di scope) yang pernah punya dokumen/pembayaran konsinyasi. @param  list<int>|null  $scope  @return Collection<int, Outlet> */
    public function outlets(?array $scope = null): Collection
    {
        return Outlet::withTrashed()
            ->tap(fn ($q) => ReportScope::applyScope($q, 'area_id', $scope))
            ->where(fn ($q) => $q
                ->whereIn('id', ConsignmentDocument::query()->select('outlet_id')->distinct())
                ->orWhereIn('id', ConsignmentPayment::query()->select('outlet_id')->distinct()))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'deleted_at']);
    }
}
