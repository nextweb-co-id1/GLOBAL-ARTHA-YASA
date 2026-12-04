<?php

namespace App\Http\Controllers\Master;

use App\Enums\ConsignmentStatus;
use App\Enums\OutletOrderStatus;
use App\Enums\OutletType;
use App\Enums\VisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\OutletFormRequest;
use App\Http\Requests\Master\StoreOutletRequest;
use App\Http\Requests\Master\UpdateOutletRequest;
use App\Models\Area;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\ConsignmentStock;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\Visit;
use App\Services\ConsignmentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Halaman Outlet (role master): kelola data toko pelanggan beserta lokasinya.
 * Hapus = soft delete (kode outlet yang terhapus tetap dianggap terpakai).
 */
class OutletController extends Controller
{
    public const PER_PAGE = 10;

    /** Jumlah kunjungan terakhir di kartu "Riwayat kunjungan". */
    public const VISIT_HISTORY = 10;

    public const ORDER_HISTORY = 10;

    /** Nilai filter status order tambahan: EC = NOO + ROO. */
    public const FILTER_EC = 'ec';

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $outlets = Outlet::query()
            ->search($filters['q'])
            ->when($filters['area'] !== '', fn (Builder $q) => $q->inArea($filters['area']))
            ->when($filters['status'] === self::FILTER_EC, fn (Builder $q) => $q->effectiveCall())
            ->when(in_array($filters['status'], OutletOrderStatus::values(), true),
                fn (Builder $q) => $q->where('order_status', $filters['status']))
            ->when($filters['type'] !== '', fn (Builder $q) => $q->where('type', $filters['type']))
            ->when($filters['aktif'] !== '', fn (Builder $q) => $q->where('is_active', $filters['aktif'] === 'aktif'))
            ->when($filters['tanpa_lokasi'] === '1', fn (Builder $q) => $q->withoutLocation())
            ->with('area:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('master.outlets.index', [
            'outlets'      => $outlets,
            'filters'      => $filters,
            'stats'        => $this->stats(),
            'totalOutlets' => Outlet::count(),
            'areaOptions'  => Area::orderBy('name')->get(['id', 'name'])->pluck('name', 'id')->all(),
        ]);
    }

    public function create(): View
    {
        return view('master.outlets.create', [
            'outlet'      => new Outlet(),
            'areaOptions' => $this->activeAreas(),
        ]);
    }

    public function store(StoreOutletRequest $request): RedirectResponse
    {
        $data = $this->payload($request);
        $data['created_by'] = $request->user()->id;

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store(Outlet::PHOTO_DIR, 'public');
        }

        // Kode otomatis diambil di dalam transaksi yang sama dengan insert.
        $outlet = DB::transaction(fn () => Outlet::create($data));

        return redirect()
            ->route('master.outlets.index')
            ->with('success', "Outlet {$outlet->name} ({$outlet->code}) berhasil ditambahkan.");
    }

    public function show(Outlet $outlet, ConsignmentService $consignments): View
    {
        $outlet->loadMissing(['area:id,name,is_active', 'creator:id,name,username']);

        // 10 kunjungan terakhir (1 query + eager load user). Yang pertama = kunjungan terakhir.
        $visits = $outlet->visits()
            ->with('user:id,name,role,deleted_at')
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->limit(self::VISIT_HISTORY)
            ->get();
        $lastVisit = $visits->first(fn (Visit $v) => $v->status !== VisitStatus::Dibatalkan);

        // 10 order terakhir (semua status) + omzet 30 hari terakhir (order terverifikasi).
        $orders = $outlet->orders()
            ->with('creator:id,name,role,deleted_at')
            ->withCount('items')
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit(self::ORDER_HISTORY)
            ->get();
        $today = CarbonImmutable::parse(DailyTask::today());
        $omzet30 = (int) $outlet->orders()->verified()
            ->inPeriod($today->subDays(29)->toDateString(), $today->toDateString())
            ->sum('total');

        // Konsinyasi: ringkasan (tervalidasi), sisa titipan per produk, 10 dokumen/pembayaran terakhir.
        $consignmentStocks = ConsignmentStock::query()->forOutlet($outlet->id)->positive()
            ->with('product:id,sku,name,deleted_at')
            ->get()
            ->sortBy(fn (ConsignmentStock $s) => $s->product?->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
        $consignmentActivity = $this->consignmentActivity($outlet);

        return view('master.outlets.show', [
            'consignmentSummary' => $consignments->outletSummary($outlet),
            'consignmentStocks' => $consignmentStocks,
            'consignmentActivity' => $consignmentActivity,
            'orders' => $orders,
            'omzet30' => $omzet30,
            'outlet' => $outlet,
            // Pengajuan perubahan data yang masih menunggu approval (maks. satu per outlet).
            'pendingChange' => OutletChangeRequest::query()->pending()->where('outlet_id', $outlet->id)->latest('id')->first(['id']),
            'visits' => $visits,
            'lastVisit' => $lastVisit,
            // Titik usulan hanya untuk outlet yang belum punya titik lokasi.
            'suggestedVisit' => $outlet->has_location ? null : $lastVisit,
        ]);
    }

    /**
     * 10 dokumen & pembayaran konsinyasi terakhir outlet (semua status), digabung & diurutkan
     * per tanggal. Dua query terbatas (masing-masing maks. 10).
     *
     * @return Collection<int, array{date: \DateTimeInterface, number: string, type: string, typeClass: string, value: int, status: ConsignmentStatus, url: string}>
     */
    private function consignmentActivity(Outlet $outlet): Collection
    {
        $documents = ConsignmentDocument::query()->forOutlet($outlet->id)
            ->orderByDesc('document_date')->orderByDesc('id')
            ->limit(self::ORDER_HISTORY)
            ->get(['id', 'number', 'type', 'status', 'total', 'document_date', 'created_at'])
            ->map(fn (ConsignmentDocument $d) => [
                'date' => $d->document_date, 'sort' => $d->document_date->format('Y-m-d').$d->created_at?->format('His'),
                'number' => $d->number, 'type' => $d->type_label, 'typeClass' => $d->type->textClass(),
                'value' => (int) $d->total, 'status' => $d->status,
                'url' => route('master.consignments.documents.show', $d->id),
            ]);

        $payments = ConsignmentPayment::query()->forOutlet($outlet->id)
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->limit(self::ORDER_HISTORY)
            ->get(['id', 'number', 'status', 'amount', 'paid_at', 'created_at'])
            ->map(fn (ConsignmentPayment $p) => [
                'date' => $p->paid_at, 'sort' => $p->paid_at->format('Y-m-d').$p->created_at?->format('His'),
                'number' => $p->number, 'type' => 'Pembayaran', 'typeClass' => 'text-emerald-700 dark:text-emerald-400',
                'value' => (int) $p->amount, 'status' => $p->status,
                'url' => route('master.consignments.payments.show', $p->id),
            ]);

        return $documents->concat($payments)
            ->sortByDesc('sort')
            ->take(self::ORDER_HISTORY)
            ->values();
    }

    /**
     * "Pakai titik ini": isi titik outlet dari titik check-in kunjungan terakhir (bukan yang dibatalkan).
     * Hanya untuk outlet yang BELUM punya titik lokasi.
     */
    public function useVisitLocation(Request $request, Outlet $outlet): RedirectResponse
    {
        if ($outlet->has_location) {
            return back()->with('error', 'Outlet ini sudah punya titik lokasi. Ubah lewat Tagging Map atau form outlet.');
        }

        $visit = $outlet->visits()
            ->where('status', '!=', VisitStatus::Dibatalkan->value)
            ->orderByDesc('check_in_at')
            ->orderByDesc('id')
            ->first(['id', 'check_in_latitude', 'check_in_longitude']);

        if ($visit === null) {
            return back()->with('error', 'Outlet ini belum pernah dikunjungi.');
        }

        $outlet->forceFill([
            'latitude'            => round((float) $visit->check_in_latitude, 7),
            'longitude'           => round((float) $visit->check_in_longitude, 7),
            'location_updated_by' => $request->user()->id,
            'location_updated_at' => now(),
        ])->save();

        return redirect()->route('master.outlets.show', $outlet)
            ->with('success', "Titik lokasi {$outlet->name} diisi dari kunjungan terakhir.");
    }

    public function edit(Outlet $outlet): View
    {
        $outlet->loadMissing('area:id,name,is_active');

        return view('master.outlets.edit', [
            'outlet'      => $outlet,
            'areaOptions' => $this->activeAreas(),
        ]);
    }

    public function update(UpdateOutletRequest $request, Outlet $outlet): RedirectResponse
    {
        $data = $this->payload($request);
        $oldPhoto = null;

        if ($request->hasFile('photo')) {
            $oldPhoto = $outlet->photo_path;
            $data['photo_path'] = $request->file('photo')->store(Outlet::PHOTO_DIR, 'public');
        }

        $outlet->update($data);

        // Foto lama dihapus setelah data baru tersimpan.
        if ($oldPhoto) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()
            ->route('master.outlets.index')
            ->with('success', "Outlet {$outlet->name} ({$outlet->code}) berhasil diperbarui.");
    }

    public function toggleStatus(Outlet $outlet): RedirectResponse
    {
        $outlet->is_active = ! $outlet->is_active;
        $outlet->save();

        $action = $outlet->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Outlet {$outlet->name} ({$outlet->code}) berhasil {$action}.");
    }

    /**
     * Hapus outlet (soft delete). Foto & riwayat tetap tersimpan.
     */
    public function destroy(Outlet $outlet): RedirectResponse
    {
        $outlet->delete();

        $message = "Outlet {$outlet->name} ({$outlet->code}) berhasil dihapus.";

        // Dari halaman daftar: kembali ke daftar dengan filter yang sama.
        $previous = url()->previous();
        $indexUrl = route('master.outlets.index');
        if (parse_url($previous, PHP_URL_PATH) === parse_url($indexUrl, PHP_URL_PATH)) {
            return redirect()->to($previous)->with('success', $message);
        }

        return redirect()->route('master.outlets.index')->with('success', $message);
    }

    /**
     * Statistik kartu atas: hanya outlet aktif (outlet terhapus tersaring SoftDeletes).
     * EC = NOO + ROO, tidak disimpan sebagai status.
     *
     * @return array{total: int, belum_order: int, noo: int, roo: int, ec: int, without_location: int}
     */
    private function stats(): array
    {
        $row = Outlet::query()
            ->active()
            ->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN order_status = ? THEN 1 ELSE 0 END) AS belum_order', [OutletOrderStatus::BelumOrder->value])
            ->selectRaw('SUM(CASE WHEN order_status = ? THEN 1 ELSE 0 END) AS noo', [OutletOrderStatus::Noo->value])
            ->selectRaw('SUM(CASE WHEN order_status = ? THEN 1 ELSE 0 END) AS roo', [OutletOrderStatus::Roo->value])
            ->selectRaw('SUM(CASE WHEN latitude IS NULL OR longitude IS NULL THEN 1 ELSE 0 END) AS without_location')
            ->first();

        $noo = (int) ($row->noo ?? 0);
        $roo = (int) ($row->roo ?? 0);

        return [
            'total'            => (int) ($row->total ?? 0),
            'belum_order'      => (int) ($row->belum_order ?? 0),
            'noo'              => $noo,
            'roo'              => $roo,
            'ec'               => $noo + $roo,
            'without_location' => (int) ($row->without_location ?? 0),
        ];
    }

    /**
     * Data tervalidasi untuk disimpan (tanpa file foto).
     *
     * @return array<string, mixed>
     */
    private function payload(OutletFormRequest $request): array
    {
        return collect($request->validated())->except('photo')->all();
    }

    private function activeAreas()
    {
        return Area::where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    /**
     * Nilai filter dari query string (nilai tidak dikenal diabaikan).
     *
     * @return array{q: string, area: string, status: string, type: string, aktif: string, tanpa_lokasi: string}
     */
    private function filters(Request $request): array
    {
        $area   = (string) $request->query('area', '');
        $status = (string) $request->query('status', '');
        $type   = (string) $request->query('type', '');
        $aktif  = (string) $request->query('aktif', '');

        return [
            'q'            => trim(mb_substr((string) $request->query('q', ''), 0, 100)),
            'area'         => ctype_digit($area) ? $area : '',
            'status'       => in_array($status, [...OutletOrderStatus::values(), self::FILTER_EC], true) ? $status : '',
            'type'         => in_array($type, OutletType::values(), true) ? $type : '',
            'aktif'        => in_array($aktif, ['aktif', 'nonaktif'], true) ? $aktif : '',
            'tanpa_lokasi' => $request->boolean('tanpa_lokasi') ? '1' : '',
        ];
    }
}
