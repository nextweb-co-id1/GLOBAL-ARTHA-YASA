<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Area;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AreaController extends Controller
{
    public const PER_PAGE = 10;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $areas = Area::query()
            ->withCount('users')
            // SEMUA ASM dari rotasi yang berjalan hari ini (lihat Area::currentAsms()).
            ->with('currentAsms:users.id,users.name,users.username,users.is_active,users.approval_status')
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $term)->orWhere('description', 'like', $term));
            })
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('is_active', $filters['status'] === 'aktif'))
            ->when($filters['assignment'] === 'ada_asm', fn (Builder $q) => $q->coveredToday())
            ->when($filters['assignment'] === 'tanpa_asm', fn (Builder $q) => $q->uncoveredToday())
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('master.areas.index', [
            'areas'      => $areas,
            'filters'    => $filters,
            'totalAreas' => Area::count(),
            'stats'      => [
                'total'     => Area::count(),
                'active'    => Area::where('is_active', true)->count(),
                'inactive'  => Area::where('is_active', false)->count(),
                // Area tanpa rotasi ASM berjalan hari ini (definisi sama dengan halaman Rotasi).
                'uncovered' => Area::uncoveredToday()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('master.areas.create', ['area' => new Area(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100', 'unique:areas,name'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active'   => ['boolean'],
        ], [
            'name.required' => 'Nama area wajib diisi.',
            'name.max'      => 'Nama area maksimal 100 karakter.',
            'name.unique'   => 'Nama area sudah dipakai.',
            'description.max' => 'Keterangan maksimal 500 karakter.',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        Area::create($data);
        return redirect()->route('master.areas.index')
            ->with('success', "Area {$data['name']} berhasil ditambahkan.");
    }

    public function edit(Area $area): View
    {
        $area->loadCount('users')->loadMissing('currentAsms:users.id,users.name,users.username,users.is_active,users.approval_status');
        return view('master.areas.edit', compact('area'));
    }

    public function update(Request $request, Area $area): RedirectResponse
    {
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100', Rule::unique('areas', 'name')->ignore($area->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active'   => ['boolean'],
        ], [
            'name.required' => 'Nama area wajib diisi.',
            'name.max'      => 'Nama area maksimal 100 karakter.',
            'name.unique'   => 'Nama area sudah dipakai.',
            'description.max' => 'Keterangan maksimal 500 karakter.',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $area->update($data);
        return redirect()->route('master.areas.index')
            ->with('success', "Area {$area->name} berhasil diperbarui.");
    }

    public function toggleStatus(Area $area): RedirectResponse
    {
        $area->is_active = ! $area->is_active;
        $area->save();
        $action = $area->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('success', "Area {$area->name} berhasil {$action}.");
    }

    /**
     * Nilai filter dari query string (nilai tidak dikenal diabaikan).
     *
     * @return array{q: string, status: string, assignment: string}
     */
    private function filters(Request $request): array
    {
        $status = (string) $request->query('status', '');
        $assignment = (string) $request->query('assignment', '');

        return [
            'q'          => trim(mb_substr((string) $request->query('q', ''), 0, 100)),
            'status'     => in_array($status, ['aktif', 'nonaktif'], true) ? $status : '',
            'assignment' => in_array($assignment, ['ada_asm', 'tanpa_asm'], true) ? $assignment : '',
        ];
    }
}

