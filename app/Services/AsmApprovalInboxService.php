<?php

namespace App\Services;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Enums\LeaveStatus;
use App\Enums\OrderStatus;
use App\Models\AsmAreaRotation;
use App\Models\Attendance;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\LeaveRequest;
use App\Models\Order;
use App\Models\User;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Kotak masuk Approval (role ASM): semua dokumen yang menunggu persetujuan ASM
 * di areanya. Hanya status menunggu, hanya jenis yang sudah ada halaman detailnya.
 *
 * Jenis yang ditampilkan:
 *   - 'order'  : Order Sales menunggu verifikasi → asm.order-recap.show
 *   - 'lapor'  : Dokumen Lapor Sales menunggu validasi → asm.report-konsinyasi.show
 *   - 'titip'  : Dokumen Titip Sales menunggu validasi → asm.sales-consignments.show
 *   - 'retur'  : Dokumen Retur Sales menunggu validasi → asm.sales-consignments.show
 *   - 'bayar'  : Pembayaran konsinyasi Sales menunggu validasi → asm.sales-consignment-payments.show
 *   - 'cuti'   : Cuti/sakit/izin Sales bawahan (users.asm_id) menunggu → asm.sales-leaves.show
 *   - 'absen'  : Absensi Sales bawahan (users.asm_id) belum diverifikasi → asm.absensi.show
 *                (sudah absen masuk; hari ini baru muncul setelah absen pulang; maksimal
 *                ABSEN_WINDOW_DAYS hari ke belakang dan tidak sebelum rotasi area ASM yang berjalan).
 *
 * order/lapor/titip/retur/bayar dibatasi area ASM (AsmScope). cuti/absen tidak terikat area
 * (lewat users.asm_id): tetap tampil walau ASM belum punya area.
 *
 * N+1 dihindari: tiap jenis memakai satu query dengan eager load, lalu digabung di PHP.
 * Paginasi manual 20 per halaman.
 */
class AsmApprovalInboxService
{
    public const PER_PAGE = 20;

    public const TYPE_ORDER = 'order';

    public const TYPE_LAPOR = 'lapor';

    public const TYPE_TITIP = 'titip';

    public const TYPE_RETUR = 'retur';

    public const TYPE_BAYAR = 'bayar';

    public const TYPE_CUTI = 'cuti';

    public const TYPE_ABSEN = 'absen';

    /** Label per jenis (urut tampil). */
    public const TYPE_LABELS = [
        self::TYPE_ORDER => 'Order Sales',
        self::TYPE_LAPOR => 'Laporan Konsinyasi',
        self::TYPE_TITIP => 'Titip Konsinyasi',
        self::TYPE_RETUR => 'Retur Konsinyasi',
        self::TYPE_BAYAR => 'Pembayaran Konsinyasi',
        self::TYPE_CUTI => 'Cuti / Sakit / Izin',
        self::TYPE_ABSEN => 'Absen Sales',
    ];

    /** Jenis yang tidak terikat area ASM (lewat users.asm_id). */
    public const AREA_FREE_TYPES = [self::TYPE_CUTI, self::TYPE_ABSEN];

    /** Absensi Sales yang belum diverifikasi hanya ditagih sejauh ini ke belakang (hari, termasuk hari ini). */
    public const ABSEN_WINDOW_DAYS = 31;

    /** Cache key prefix untuk hitungan per ASM. */
    private const CACHE_PREFIX = 'asm_approval_count.';

    // -------------------------------------------------------------------------
    // HITUNGAN MENU
    // -------------------------------------------------------------------------

    /**
     * Jumlah total item menunggu untuk ASM ini (dipakai menu sidebar).
     * Di-cache sebentar supaya tidak query setiap render layout.
     */
    public function menuCount(User $asm): int
    {
        $key = self::CACHE_PREFIX.$asm->id;
        $ttl = (int) config('approvals.menu_count_ttl', 60);

        return (int) Cache::remember($key, $ttl, fn () => $this->totalPending($asm));
    }

    public function forgetMenuCount(User $asm): void
    {
        Cache::forget(self::CACHE_PREFIX.$asm->id);
    }

    /**
     * Jumlah total item menunggu (tanpa cache).
     */
    public function totalPending(User $asm): int
    {
        return array_sum($this->countsByType(AsmScope::for($asm)->areaIds(), $asm));
    }

    // -------------------------------------------------------------------------
    // FILTER
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $query
     * @return array{type: string, sales: int, dari: ?string, sampai: ?string, q: string, page: int}
     */
    public function filters(array $query): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $type = $get('jenis');
        $sales = $get('sales');
        $dari = $get('dari');
        $sampai = $get('sampai');
        $page = $get('page');
        $q = $get('q');

        return [
            'type' => array_key_exists($type, self::TYPE_LABELS) ? $type : '',
            'sales' => ctype_digit($sales) ? (int) $sales : 0,
            'dari' => $this->validDate($dari),
            'sampai' => $this->validDate($sampai),
            'q' => mb_substr($q, 0, 100),
            'page' => ctype_digit($page) && (int) $page > 0 ? (int) $page : 1,
        ];
    }

    // -------------------------------------------------------------------------
    // DAFTAR (PAGINASI MANUAL)
    // -------------------------------------------------------------------------

    /**
     * Gabungan semua item menunggu, urutkan terlama dulu, paginasi manual.
     *
     * @param  array{type: string, sales: int, dari: ?string, sampai: ?string, q: string, page: int}  $filters
     * @param  list<int>  $areaIds
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(array $filters, array $areaIds, ?string $path = null, ?User $asm = null): LengthAwarePaginator
    {
        $asm ??= auth()->user();
        $types = $filters['type'] !== '' ? [$filters['type']] : array_keys(self::TYPE_LABELS);
        $items = collect();

        foreach ($types as $type) {
            // Tanpa area: hanya jenis yang tidak terikat area (cuti, absen) yang bisa tampil.
            if ($areaIds === [] && ! in_array($type, self::AREA_FREE_TYPES, true)) {
                continue;
            }
            $items = $items->concat($this->fetchItems($type, $areaIds, $filters, $asm));
        }

        // Urutkan terlama dulu (ascending submitted_at)
        $items = $items->sortBy(fn (array $item) => $item['submitted_at']->getTimestamp())->values();

        $total = $items->count();
        $page = $filters['page'];
        $paged = $items->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values();

        return new LengthAwarePaginator($paged, $total, self::PER_PAGE, $page, [
            'path' => $path ?? LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Hitungan per jenis untuk kartu ringkasan (semua kunci TYPE_LABELS selalu ada).
     *
     * @param  list<int>  $areaIds
     * @return array<string, int>
     */
    public function countsByType(array $areaIds, ?User $asm = null): array
    {
        $asm ??= auth()->user();
        $hasAsm = $asm instanceof User;

        $counts = array_fill_keys(array_keys(self::TYPE_LABELS), 0);
        $counts[self::TYPE_CUTI] = $hasAsm ? $this->pendingCutiCount($asm) : 0;
        $counts[self::TYPE_ABSEN] = $hasAsm ? $this->pendingAbsenQuery($asm)->count() : 0;

        if ($areaIds === []) {
            return $counts;
        }

        return array_merge($counts, [
            self::TYPE_ORDER => $this->pendingOrderCount($areaIds),
            self::TYPE_LAPOR => $this->pendingLaporCount($areaIds),
            self::TYPE_TITIP => $this->pendingDocumentQuery(ConsignmentDocumentType::Titip, $areaIds)->count(),
            self::TYPE_RETUR => $this->pendingDocumentQuery(ConsignmentDocumentType::Retur, $areaIds)->count(),
            self::TYPE_BAYAR => $this->pendingPaymentQuery($areaIds)->count(),
        ]);
    }

    // -------------------------------------------------------------------------
    // FETCH PER JENIS
    // -------------------------------------------------------------------------

    /**
     * Ambil semua item menunggu untuk satu jenis, sudah dikonversi ke array seragam.
     *
     * @param  list<int>  $areaIds
     * @param  array{type: string, sales: int, dari: ?string, sampai: ?string, q: string, page: int}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchItems(string $type, array $areaIds, array $filters, ?User $asm = null): Collection
    {
        return match ($type) {
            self::TYPE_ORDER => $this->fetchOrders($areaIds, $filters),
            self::TYPE_LAPOR => $this->fetchLapor($areaIds, $filters),
            self::TYPE_TITIP => $this->fetchDocuments(ConsignmentDocumentType::Titip, self::TYPE_TITIP, $areaIds, $filters),
            self::TYPE_RETUR => $this->fetchDocuments(ConsignmentDocumentType::Retur, self::TYPE_RETUR, $areaIds, $filters),
            self::TYPE_BAYAR => $this->fetchPayments($areaIds, $filters),
            self::TYPE_CUTI => $asm instanceof User ? $this->fetchCuti($asm, $filters) : collect(),
            self::TYPE_ABSEN => $asm instanceof User ? $this->fetchAbsen($asm, $filters) : collect(),
            default => collect(),
        };
    }

    /**
     * Cuti/sakit/izin Sales bawahan (users.asm_id) yang menunggu keputusan ASM.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchCuti(User $asm, array $filters): Collection
    {
        $query = $this->pendingCutiQuery($asm)
            ->with('user:id,name')
            ->orderBy('created_at')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->where('user_id', $filters['sales']);
        }
        if ($filters['dari'] !== null) {
            $query->where('end_date', '>=', $filters['dari']);
        }
        if ($filters['sampai'] !== null) {
            $query->where('start_date', '<=', $filters['sampai']);
        }
        if ($filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn ($w) => $w->where('reason', 'like', $like)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)));
        }

        return $query->get()->map(fn (LeaveRequest $l) => [
            'id' => $l->id,
            'type' => self::TYPE_CUTI,
            'type_label' => self::TYPE_LABELS[self::TYPE_CUTI],
            'number' => $l->typeLabel().' · '.LeaveRequestService::days($l).' hari',
            'submitter' => $l->user?->name ?? '-',
            'outlet' => $l->start_date->locale('id')->isoFormat('D MMM')
                .($l->start_date->equalTo($l->end_date) ? '' : ' – '.$l->end_date->locale('id')->isoFormat('D MMM YYYY')),
            'outlet_code' => '',
            'submitted_at' => CarbonImmutable::parse($l->created_at)->setTimezone('Asia/Jakarta'),
            'value' => 0,
            'detail_url' => route('asm.sales-leaves.show', $l->id),
        ]);
    }

    private function pendingCutiQuery(User $asm): Builder
    {
        return LeaveRequest::query()
            ->where('status', LeaveStatus::Pending->value)
            // Relasi user memakai withTrashed: akun Sales yang dihapus tidak ikut ditagih verifikasi.
            ->whereHas('user', fn ($u) => $u->whereNull('users.deleted_at')->where('role', User::ROLE_SALES)->where('asm_id', $asm->id));
    }

    private function pendingCutiCount(User $asm): int
    {
        return $this->pendingCutiQuery($asm)->count();
    }

    /**
     * Absensi Sales bawahan (users.asm_id) yang belum diverifikasi.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchAbsen(User $asm, array $filters): Collection
    {
        $query = $this->pendingAbsenQuery($asm)
            ->with('user:id,name', 'area:id,name')
            ->orderBy('date')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->where('user_id', $filters['sales']);
        }
        if ($filters['dari'] !== null) {
            $query->where('date', '>=', $filters['dari']);
        }
        if ($filters['sampai'] !== null) {
            $query->where('date', '<=', $filters['sampai']);
        }
        if ($filters['q'] !== '') {
            $like = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->whereHas('user', fn ($u) => $u->where('name', 'like', $like));
        }

        return $query->get()->map(function (Attendance $a) {
            $time = 'Masuk '.Attendance::time($a->check_in_at)
                .' · '.($a->check_out_at ? 'Pulang '.Attendance::time($a->check_out_at) : 'Belum pulang');
            $late = $a->check_in_status === 'terlambat'
                ? ' · Terlambat '.Attendance::lateLabel((int) $a->late_minutes)
                    .($a->late_reason ? ' ('.\Illuminate\Support\Str::limit($a->late_reason, 60).')' : ' (tanpa alasan)')
                : '';

            return [
                'id' => $a->id,
                'type' => self::TYPE_ABSEN,
                'type_label' => self::TYPE_LABELS[self::TYPE_ABSEN],
                'number' => 'Absen '.$a->date->locale('id')->isoFormat('D MMM YYYY'),
                'submitter' => $a->user?->name ?? '-',
                'outlet' => $time.$late,
                'outlet_code' => $a->area?->name ?? '',
                'submitted_at' => CarbonImmutable::parse($a->check_out_at ?? $a->check_in_at)->setTimezone('Asia/Jakarta'),
                'value' => 0,
                'detail_url' => route('asm.absensi.show', $a->id),
            ];
        });
    }

    /**
     * Absensi Sales bawahan belum diverifikasi: sudah absen masuk; hari ini baru muncul setelah
     * absen pulang (hari lalu tetap muncul walau lupa pulang); tidak lebih lama dari absenSince().
     */
    public function pendingAbsenQuery(User $asm): Builder
    {
        $today = AsmAreaRotation::today();

        return Attendance::query()
            ->whereNull('verified_at')
            ->whereNotNull('check_in_at')
            ->where('date', '>=', $this->absenSince($asm))
            ->where(fn ($q) => $q->whereNotNull('check_out_at')->orWhere('date', '<', $today))
            // Relasi user memakai withTrashed: akun Sales yang dihapus tidak ikut ditagih verifikasi.
            ->whereHas('user', fn ($u) => $u->whereNull('users.deleted_at')->where('role', User::ROLE_SALES)->where('asm_id', $asm->id));
    }

    /**
     * Tanggal awal tagihan verifikasi absen: ABSEN_WINDOW_DAYS hari ke belakang (termasuk hari ini),
     * dan tidak sebelum awal rotasi area ASM yang sedang berjalan (bila ada).
     */
    private function absenSince(User $asm): string
    {
        $today = AsmAreaRotation::today();
        $since = CarbonImmutable::parse($today)->subDays(self::ABSEN_WINDOW_DAYS - 1)->toDateString();

        $rotationStart = AsmAreaRotation::query()
            ->where('asm_id', $asm->id)
            ->whereDate('start_date', '<=', $today)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
            ->min('start_date');

        if ($rotationStart !== null) {
            $since = max($since, CarbonImmutable::parse($rotationStart)->toDateString());
        }

        return $since;
    }

    /**
     * Order Sales menunggu verifikasi.
     *
     * @param  list<int>  $areaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchOrders(array $areaIds, array $filters): Collection
    {
        $query = Order::query()
            ->forArea($areaIds)
            ->where('status', OrderStatus::MenungguVerifikasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->with('outlet:id,code,name', 'creator:id,name')
            ->orderBy('order_date')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->createdBy($filters['sales']);
        }

        if ($filters['dari'] !== null) {
            $query->where('order_date', '>=', $filters['dari']);
        }

        if ($filters['sampai'] !== null) {
            $query->where('order_date', '<=', $filters['sampai']);
        }

        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }

        return $query->get()->map(fn (Order $o) => [
            'id' => $o->id,
            'type' => self::TYPE_ORDER,
            'type_label' => self::TYPE_LABELS[self::TYPE_ORDER],
            'number' => $o->number,
            'submitter' => $o->creator?->name ?? '-',
            'outlet' => $o->outlet?->name ?? '-',
            'outlet_code' => $o->outlet?->code ?? '',
            'submitted_at' => CarbonImmutable::parse($o->created_at)->setTimezone('Asia/Jakarta'),
            'value' => (int) $o->total,
            'detail_url' => route('asm.order-recap.show', $o->id),
        ]);
    }

    /**
     * Dokumen Lapor Sales menunggu validasi.
     *
     * @param  list<int>  $areaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchLapor(array $areaIds, array $filters): Collection
    {
        $query = ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)
            ->forArea($areaIds)
            ->where('status', ConsignmentStatus::MenungguValidasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->with('outlet:id,code,name', 'creator:id,name')
            ->orderBy('document_date')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->createdBy($filters['sales']);
        }

        if ($filters['dari'] !== null) {
            $query->where('document_date', '>=', $filters['dari']);
        }

        if ($filters['sampai'] !== null) {
            $query->where('document_date', '<=', $filters['sampai']);
        }

        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }

        return $query->get()->map(fn (ConsignmentDocument $d) => [
            'id' => $d->id,
            'type' => self::TYPE_LAPOR,
            'type_label' => self::TYPE_LABELS[self::TYPE_LAPOR],
            'number' => $d->number,
            'submitter' => $d->creator?->name ?? '-',
            'outlet' => $d->outlet?->name ?? '-',
            'outlet_code' => $d->outlet?->code ?? '',
            'submitted_at' => CarbonImmutable::parse($d->created_at)->setTimezone('Asia/Jakarta'),
            'value' => (int) $d->total,
            'detail_url' => route('asm.report-konsinyasi.show', $d->id),
        ]);
    }

    /**
     * Dokumen Titip / Retur Sales menunggu validasi (area ASM).
     *
     * @param  list<int>  $areaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchDocuments(ConsignmentDocumentType $docType, string $type, array $areaIds, array $filters): Collection
    {
        $query = $this->pendingDocumentQuery($docType, $areaIds)
            ->with('outlet:id,code,name', 'creator:id,name')
            ->orderBy('document_date')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->createdBy($filters['sales']);
        }
        $query->inPeriod($filters['dari'], $filters['sampai']);
        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }

        return $query->get()->map(fn (ConsignmentDocument $d) => [
            'id' => $d->id,
            'type' => $type,
            'type_label' => self::TYPE_LABELS[$type],
            'number' => $d->number,
            'submitter' => $d->creator?->name ?? '-',
            'outlet' => $d->outlet?->name ?? '-',
            'outlet_code' => $d->outlet?->code ?? '',
            'submitted_at' => CarbonImmutable::parse($d->created_at)->setTimezone('Asia/Jakarta'),
            'value' => (int) $d->total,
            'detail_url' => route('asm.sales-consignments.show', $d->id),
        ]);
    }

    /** @param  list<int>  $areaIds */
    private function pendingDocumentQuery(ConsignmentDocumentType $docType, array $areaIds): Builder
    {
        return ConsignmentDocument::query()
            ->type($docType)
            ->forArea($areaIds)
            ->where('status', ConsignmentStatus::MenungguValidasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES));
    }

    /**
     * Pembayaran konsinyasi Sales menunggu validasi (area ASM).
     *
     * @param  list<int>  $areaIds
     * @return Collection<int, array<string, mixed>>
     */
    private function fetchPayments(array $areaIds, array $filters): Collection
    {
        $query = $this->pendingPaymentQuery($areaIds)
            ->with('outlet:id,code,name', 'creator:id,name')
            ->orderBy('paid_at')
            ->orderBy('id');

        if ($filters['sales'] > 0) {
            $query->createdBy($filters['sales']);
        }
        $query->inPeriod($filters['dari'], $filters['sampai']);
        if ($filters['q'] !== '') {
            $query->search($filters['q']);
        }

        return $query->get()->map(fn (ConsignmentPayment $p) => [
            'id' => $p->id,
            'type' => self::TYPE_BAYAR,
            'type_label' => self::TYPE_LABELS[self::TYPE_BAYAR],
            'number' => $p->number,
            'submitter' => $p->creator?->name ?? '-',
            'outlet' => $p->outlet?->name ?? '-',
            'outlet_code' => $p->outlet?->code ?? '',
            'submitted_at' => CarbonImmutable::parse($p->created_at)->setTimezone('Asia/Jakarta'),
            'value' => (int) $p->amount,
            'detail_url' => route('asm.sales-consignment-payments.show', $p->id),
        ]);
    }

    /** @param  list<int>  $areaIds */
    private function pendingPaymentQuery(array $areaIds): Builder
    {
        return ConsignmentPayment::query()
            ->whereIn('area_id', $areaIds)
            ->where('status', ConsignmentStatus::MenungguValidasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES));
    }

    // -------------------------------------------------------------------------
    // HITUNGAN PRIVAT
    // -------------------------------------------------------------------------

    /** @param  list<int>  $areaIds */
    private function pendingOrderCount(array $areaIds): int
    {
        return Order::query()
            ->forArea($areaIds)
            ->where('status', OrderStatus::MenungguVerifikasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->count();
    }

    /** @param  list<int>  $areaIds */
    private function pendingLaporCount(array $areaIds): int
    {
        return ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)
            ->forArea($areaIds)
            ->where('status', ConsignmentStatus::MenungguValidasi)
            ->whereHas('creator', fn ($q) => $q->where('role', User::ROLE_SALES))
            ->count();
    }

    // -------------------------------------------------------------------------
    // HELPER
    // -------------------------------------------------------------------------

    private function validDate(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)?->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
