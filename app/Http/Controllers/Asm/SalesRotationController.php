<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\EndSalesRotationRequest;
use App\Http\Requests\Asm\StoreSalesRotationRequest;
use App\Http\Requests\Asm\UpdateSalesRotationRequest;
use App\Models\Area;
use App\Models\SalesAreaRotation;
use App\Models\User;
use App\Services\SalesRotationService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rotasi Area Sales (role ASM): ASM membagi area kerja tiap sales miliknya per periode.
 * Mengikuti pola Master\AsmRotationController. Validasi lewat Form Request, aturan bisnis
 * lewat SalesRotationService.
 *
 * - Hanya rotasi milik sales ASM ini (users.asm_id); rotasi lain -> 404 (Route::bind
 *   'salesRotation' di AppServiceProvider).
 * - Pilihan area hanya area ASM saat ini (AsmScope).
 */
class SalesRotationController extends Controller
{
    public const PER_PAGE = 15;

    /** Nilai filter status di query string. Kosong = berjalan + terjadwal (default), "semua" = semua status. */
    public const STATUS_FILTERS = [
        'semua' => null,
        'berjalan' => SalesAreaRotation::STATUS_RUNNING,
        'terjadwal' => SalesAreaRotation::STATUS_SCHEDULED,
        'selesai' => SalesAreaRotation::STATUS_FINISHED,
    ];

    public const NO_AREA_MESSAGE = 'Anda belum ditugaskan ke area mana pun. Hubungi Master.';

    public function __construct(private readonly SalesRotationService $service)
    {
    }

    public function index(Request $request): View
    {
        $asm = $request->user();
        $scope = AsmScope::for($asm);
        $areaOptions = $scope->areas()->where('is_active', true)->values();
        $salesOptions = $this->salesOptions($asm);
        $filters = $this->filters($request, $areaOptions, $salesOptions);

        $rotations = SalesAreaRotation::query()
            ->select('sales_area_rotations.*')
            ->join('users as s', 's.id', '=', 'sales_area_rotations.sales_id')
            ->ownedByAsm($asm->id)
            ->with(['sales:id,name,username,deleted_at', 'area:id,name'])
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->where('s.name', 'like', $term)
                    ->orWhere('s.username', 'like', $term));
            })
            ->when($filters['area'] !== '', fn (Builder $q) => $q->where('sales_area_rotations.area_id', $filters['area']))
            ->when($filters['sales'] !== '', fn (Builder $q) => $q->where('sales_area_rotations.sales_id', $filters['sales']))
            ->when($filters['status'] === '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->running()->orWhere(fn (Builder $s) => $s->scheduled())))
            ->when($filters['status'] === 'berjalan', fn (Builder $q) => $q->running())
            ->when($filters['status'] === 'terjadwal', fn (Builder $q) => $q->scheduled())
            ->when($filters['status'] === 'selesai', fn (Builder $q) => $q->finished())
            ->orderByStatus()
            ->orderBy('s.name')
            ->orderBy('sales_area_rotations.start_date')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Sales operasional milik ASM yang tidak punya rotasi berjalan hari ini. Rotasi yang
        // diakhiri hari ini (tombol Akhiri) tidak dihitung, jadi sales langsung "tanpa area".
        $assignedIds = SalesAreaRotation::query()->running()
            ->where(fn (Builder $q) => $this->notEndedToday($q))
            ->whereIn('sales_id', $salesOptions->pluck('id'))
            ->distinct()
            ->pluck('sales_id');
        $unassigned = $salesOptions->whereNotIn('id', $assignedIds)->values();

        return view('asm.sales-rotations.index', [
            'rotations'       => $rotations,
            'filters'         => $filters,
            'hasAreas'        => $scope->hasAreas(),
            'totalRotations'  => SalesAreaRotation::query()->ownedByAsm($asm->id)->count(),
            'stats'           => [
                'assigned'   => $salesOptions->count() - $unassigned->count(),
                'sales'      => $salesOptions->count(),
                'unassigned' => $unassigned->count(),
                'scheduled'  => SalesAreaRotation::query()->scheduled()->whereIn('sales_id', $salesOptions->pluck('id'))->count(),
            ],
            'unassignedSales' => $unassigned,
            'areaOptions'     => $areaOptions,
            'salesOptions'    => $salesOptions,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! AsmScope::for($request->user())->hasAreas()) {
            return redirect()->route('asm.sales-rotations.index')->with('error', self::NO_AREA_MESSAGE);
        }

        $salesId = is_scalar($request->query('sales_id')) && ctype_digit((string) $request->query('sales_id'))
            ? (int) $request->query('sales_id')
            : null;
        $today = SalesAreaRotation::today();

        // Sales yang rotasinya baru diakhiri hari ini masih tercatat sampai hari ini (tanggal
        // inklusif), jadi rotasi barunya paling cepat mulai besok supaya tidak bentrok.
        $endedToday = $salesId !== null && SalesAreaRotation::query()
            ->where('sales_id', $salesId)
            ->whereDate('end_date', $today)
            ->exists();

        $rotation = new SalesAreaRotation([
            'sales_id' => $salesId,
            'start_date' => $endedToday ? CarbonImmutable::parse($today)->addDay()->toDateString() : $today,
        ]);

        return view('asm.sales-rotations.create', $this->formData($request->user(), $rotation));
    }

    public function store(StoreSalesRotationRequest $request): RedirectResponse
    {
        $rotation = $this->service->create($request->validated(), $request->user());

        return redirect()
            ->route('asm.sales-rotations.index')
            ->with('success', $this->message($rotation, 'disimpan'));
    }

    public function edit(Request $request, SalesAreaRotation $salesRotation): View|RedirectResponse
    {
        if ($salesRotation->isFinished()) {
            return redirect()
                ->route('asm.sales-rotations.index')
                ->with('error', 'Rotasi yang sudah selesai tidak bisa diubah.');
        }

        $salesRotation->loadMissing(['sales:id,name,username,deleted_at', 'area:id,name']);

        return view('asm.sales-rotations.edit', $this->formData($request->user(), $salesRotation));
    }

    public function update(UpdateSalesRotationRequest $request, SalesAreaRotation $salesRotation): RedirectResponse
    {
        if ($salesRotation->isFinished()) {
            return redirect()
                ->route('asm.sales-rotations.index')
                ->with('error', 'Rotasi yang sudah selesai tidak bisa diubah.');
        }

        $rotation = $this->service->update($salesRotation, $request->validated());

        return redirect()
            ->route('asm.sales-rotations.index')
            ->with('success', $this->message($rotation, 'disimpan'));
    }

    public function destroy(SalesAreaRotation $salesRotation): RedirectResponse
    {
        $message = $this->message($salesRotation, 'dihapus');

        try {
            $this->service->delete($salesRotation);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $message);
    }

    public function end(EndSalesRotationRequest $request, SalesAreaRotation $salesRotation): RedirectResponse
    {
        try {
            // Tanpa end_date: tanggal selesai = hari ini (WIB). Dialog Akhiri tidak mengirim tanggal.
            $rotation = $this->service->end($salesRotation, $request->validated('end_date'), $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $this->message($rotation, 'diakhiri'));
    }

    /**
     * Rotasi yang TIDAK diakhiri hari ini lewat tombol Akhiri (ended_by terisi dan end_date = hari ini).
     * Rotasi seperti itu secara tanggal masih "berjalan" sampai akhir hari, tetapi di halaman ini
     * sales-nya dianggap sudah tanpa area.
     */
    private function notEndedToday(Builder $query): void
    {
        $query->whereNull('ended_by')
            ->orWhereNull('end_date')
            ->orWhereDate('end_date', '!=', SalesAreaRotation::today());
    }

    /** "Rotasi Andi di area Mojosari berhasil disimpan." */
    private function message(SalesAreaRotation $rotation, string $action): string
    {
        $rotation->loadMissing(['sales:id,name,deleted_at', 'area:id,name']);

        return "Rotasi {$rotation->sales?->name} di area {$rotation->area?->name} berhasil {$action}.";
    }

    /**
     * Sales yang bisa dipilih: role sales milik ASM ini, aktif, approved, tidak terhapus.
     *
     * @return Collection<int, User>
     */
    private function salesOptions(User $asm): Collection
    {
        return User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $asm->id)
            ->orderBy('name')
            ->get(['id', 'name', 'username']);
    }

    /**
     * Data form tambah/ubah. Info penugasan tiap sales dikirim sebagai JSON (dibaca Alpine, tanpa AJAX):
     * - current : rotasi berjalan hari ini {area, since}
     * - active  : rotasi berjalan/terjadwal terdekat selain rotasi ini {area, since, until, status}
     *             (dasar kotak amber "akhiri rotasi sebelumnya").
     *
     * @return array<string, mixed>
     */
    private function formData(User $asm, SalesAreaRotation $rotation): array
    {
        $sales = $this->salesOptions($asm);

        $open = SalesAreaRotation::query()
            ->with('area:id,name')
            ->whereIn('sales_id', $sales->pluck('id'))
            ->where(fn (Builder $q) => $q->running()->orWhere(fn (Builder $s) => $s->scheduled()))
            ->when($rotation->exists, fn (Builder $q) => $q->whereKeyNot($rotation->id))
            ->orderByStatus()
            ->orderBy('start_date')
            ->get()
            ->groupBy('sales_id');

        $info = fn (SalesAreaRotation $r) => [
            'area' => $r->area?->name,
            'since' => SalesAreaRotation::formatDate($r->start_date),
            'until' => $r->end_date ? SalesAreaRotation::formatDate($r->end_date) : null,
            'status' => $r->status,
        ];

        $salesInfo = $sales->mapWithKeys(function (User $s) use ($open, $info) {
            $rows = $open->get($s->id, collect());
            $current = $rows->first(fn (SalesAreaRotation $r) => $r->isRunning());

            return [$s->id => [
                'current' => $current ? $info($current) : null,
                'active' => $rows->isNotEmpty() ? $info($rows->first()) : null,
            ]];
        });

        return [
            'rotation'     => $rotation,
            'salesOptions' => $sales,
            'areaOptions'  => AsmScope::for($asm)->areas()->where('is_active', true)->values(),
            'salesInfo'    => $salesInfo,
        ];
    }

    /**
     * @param  Collection<int, Area>  $areaOptions
     * @param  Collection<int, User>  $salesOptions
     * @return array{q: string, area: string, sales: string, status: string}
     */
    private function filters(Request $request, Collection $areaOptions, Collection $salesOptions): array
    {
        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $status = $get('status');
        $area = $get('area');
        $sales = $get('sales');

        return [
            'q'      => mb_substr($get('q'), 0, 100),
            'area'   => ctype_digit($area) && $areaOptions->contains('id', (int) $area) ? $area : '',
            'sales'  => ctype_digit($sales) && $salesOptions->contains('id', (int) $sales) ? $sales : '',
            'status' => array_key_exists($status, self::STATUS_FILTERS) ? $status : '',
        ];
    }
}
