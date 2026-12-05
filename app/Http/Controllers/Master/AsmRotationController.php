<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\EndAsmRotationRequest;
use App\Http\Requests\Master\StoreAsmRotationRequest;
use App\Http\Requests\Master\UpdateAsmRotationRequest;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use App\Services\AsmRotationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rotasi Area ASM (role master): master membagi area kerja tiap ASM per periode.
 * Validasi lewat Form Request, aturan bisnis lewat AsmRotationService.
 */
class AsmRotationController extends Controller
{
    public const PER_PAGE = 15;

    /** Nilai filter status di query string. Kosong = semua status. */
    public const STATUS_FILTERS = [AsmAreaRotation::STATUS_RUNNING, AsmAreaRotation::STATUS_SCHEDULED, AsmAreaRotation::STATUS_FINISHED];

    public function __construct(private readonly AsmRotationService $service)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $rotations = AsmAreaRotation::query()
            ->with(['asm:id,name,username,is_active,approval_status,deleted_at', 'area:id,name,is_active'])
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->whereHas('asm', fn (Builder $a) => $a->where(fn (Builder $w) => $w
                    ->where('name', 'like', $term)->orWhere('username', 'like', $term)));
            })
            ->when($filters['asm'] !== '', fn (Builder $q) => $q->where('asm_id', $filters['asm']))
            ->when($filters['area'] !== '', fn (Builder $q) => $q->where('area_id', $filters['area']))
            ->when($filters['status'] === AsmAreaRotation::STATUS_RUNNING, fn (Builder $q) => $q->running())
            ->when($filters['status'] === AsmAreaRotation::STATUS_SCHEDULED, fn (Builder $q) => $q->scheduled())
            ->when($filters['status'] === AsmAreaRotation::STATUS_FINISHED, fn (Builder $q) => $q->finished())
            ->when($filters['dari'] !== '' || $filters['sampai'] !== '', fn (Builder $q) => $q->intersecting(
                $filters['dari'] !== '' ? $filters['dari'] : null,
                $filters['sampai'] !== '' ? $filters['sampai'] : null,
            ))
            // Berjalan, akan datang, selesai; di dalam tiap status yang terbaru dulu.
            ->orderByStatus()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $uncovered = Area::query()->where('is_active', true)->uncoveredToday()->orderBy('name')->get(['id', 'name']);

        return view('master.asm-rotations.index', [
            'rotations'      => $rotations,
            'filters'        => $filters,
            'totalRotations' => AsmAreaRotation::count(),
            'stats'          => [
                'running'   => AsmAreaRotation::query()->running()->count(),
                'scheduled' => AsmAreaRotation::query()->scheduled()->count(),
                'finished'  => AsmAreaRotation::query()->finished()->count(),
                'uncovered' => $uncovered->count(),
                'areas'     => Area::query()->where('is_active', true)->count(),
            ],
            'uncoveredAreas' => $uncovered,
            'areaOptions'    => ['' => 'Semua area'] + Area::orderBy('name')->get(['id', 'name', 'is_active'])
                ->mapWithKeys(fn (Area $a) => [(string) $a->id => $a->name.($a->is_active ? '' : ' (nonaktif)')])->all(),
            'asmOptions'     => ['' => 'Semua ASM'] + User::query()->where('role', User::ROLE_ASM)->orderBy('name')
                ->get(['id', 'name', 'username', 'is_active', 'approval_status'])
                ->mapWithKeys(fn (User $u) => [(string) $u->id => "{$u->name} (@{$u->username})"
                    .($u->is_active && $u->isApproved() ? '' : ' · nonaktif')])->all(),
        ]);
    }

    public function create(Request $request): View
    {
        $rotation = new AsmAreaRotation([
            'area_id' => ctype_digit((string) $request->query('area_id')) ? (int) $request->query('area_id') : null,
            'start_date' => AsmAreaRotation::today(),
        ]);

        return view('master.asm-rotations.create', $this->formData($rotation));
    }

    public function store(StoreAsmRotationRequest $request): RedirectResponse
    {
        $rotation = $this->service->create($request->validated(), $request->user());

        return redirect()
            ->route('master.asm-rotations.index')
            ->with('success', $this->message($rotation, 'disimpan'));
    }

    public function edit(AsmAreaRotation $rotation): View
    {
        $rotation->loadMissing(['asm:id,name,username,is_active,approval_status,deleted_at', 'area:id,name,is_active']);

        return view('master.asm-rotations.edit', $this->formData($rotation));
    }

    public function update(UpdateAsmRotationRequest $request, AsmAreaRotation $rotation): RedirectResponse
    {
        $rotation = $this->service->update($rotation, $request->validated());

        return redirect()
            ->route('master.asm-rotations.index')
            ->with('success', $this->message($rotation, 'disimpan'));
    }

    public function destroy(AsmAreaRotation $rotation): RedirectResponse
    {
        $message = $this->message($rotation, 'dihapus');

        $this->service->delete($rotation);

        return back()->with('success', $message);
    }

    public function end(EndAsmRotationRequest $request, AsmAreaRotation $rotation): RedirectResponse
    {
        try {
            $rotation = $this->service->end($rotation, $request->validated('end_date'), $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $this->message($rotation, 'diakhiri'));
    }

    /**
     * "Rotasi Suwanto di area Mojosari berhasil disimpan."
     */
    private function message(AsmAreaRotation $rotation, string $action): string
    {
        $rotation->loadMissing(['asm:id,name,deleted_at', 'area:id,name']);

        return "Rotasi {$rotation->asm?->name} di area {$rotation->area?->name} berhasil {$action}.";
    }

    /**
     * Data form tambah/ubah. Opsi <x-searchable-select> (hanya ASM operasional & area aktif;
     * saat ubah, ASM/area rotasi itu tetap tampil walau kini nonaktif) + info rotasi tiap ASM
     * dan pemegang tiap area (JSON, dibaca Alpine, tanpa AJAX).
     *
     * @return array<string, mixed>
     */
    private function formData(AsmAreaRotation $rotation): array
    {
        $asms = User::query()
            ->where('role', User::ROLE_ASM)
            ->where(fn (Builder $q) => $q->where(fn (Builder $ok) => $ok->operational())
                ->when($rotation->asm_id, fn (Builder $w) => $w->orWhere('id', $rotation->asm_id)))
            ->orderBy('name')
            ->get(['id', 'name', 'username', 'is_active', 'approval_status']);

        $areas = Area::query()
            ->where(fn (Builder $q) => $q->where('is_active', true)
                ->when($rotation->area_id, fn (Builder $w) => $w->orWhere('id', $rotation->area_id)))
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        // Rotasi berjalan & akan datang (selain rotasi ini): info bentrok ASM & pemegang area.
        $open = AsmAreaRotation::query()
            ->with(['asm:id,name,deleted_at', 'area:id,name'])
            ->where(fn (Builder $q) => $q->running()->orWhere(fn (Builder $s) => $s->scheduled()))
            ->when($rotation->exists, fn (Builder $q) => $q->whereKeyNot($rotation->id))
            ->orderByStatus()
            ->orderBy('start_date')
            ->get();

        $describe = fn (AsmAreaRotation $r) => [
            'area_id' => (string) $r->area_id,
            'asm' => $r->asm?->name,
            'area' => $r->area?->name,
            'period' => $r->period_label,
            'status' => $r->status_label,
        ];

        return [
            'rotation'    => $rotation,
            'asmOptions'  => $asms->mapWithKeys(fn (User $u) => [(string) $u->id => "{$u->name} (@{$u->username})"
                .($u->is_active && $u->isApproved() ? '' : ' · nonaktif')])->all(),
            'areaOptions' => $areas->mapWithKeys(fn (Area $a) => [(string) $a->id => $a->name.($a->is_active ? '' : ' (nonaktif)')])->all(),
            'asmRotations' => $open->groupBy('asm_id')->map(fn ($rows) => $rows->map($describe)->values()),
            'areaHolders'  => $open->filter(fn (AsmAreaRotation $r) => $r->isRunning())
                ->groupBy('area_id')->map(fn ($rows) => $rows->map($describe)->values()),
        ];
    }

    /**
     * Filter dari query string; nilai tidak dikenal / format salah diabaikan (tanpa error).
     *
     * @return array{q: string, asm: string, area: string, status: string, dari: string, sampai: string}
     */
    private function filters(Request $request): array
    {
        $status = (string) $request->query('status', '');
        $area = (string) $request->query('area', '');
        $asm = (string) $request->query('asm', '');
        $from = $this->validDate($request->query('dari'));
        $to = $this->validDate($request->query('sampai'));

        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'q'      => trim(mb_substr((string) $request->query('q', ''), 0, 100)),
            'asm'    => ctype_digit($asm) ? $asm : '',
            'area'   => ctype_digit($area) ? $area : '',
            'status' => in_array($status, self::STATUS_FILTERS, true) ? $status : '',
            'dari'   => $from,
            'sampai' => $to,
        ];
    }

    /** "Y-m-d" yang valid, atau "" (mis. "2026-02-31" / "abc" diabaikan). */
    private function validDate(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return '';
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y) ? $value : '';
    }
}
