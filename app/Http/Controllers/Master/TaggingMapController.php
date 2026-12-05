<?php

namespace App\Http\Controllers\Master;

use App\Enums\OutletOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\UpdateOutletLocationRequest;
use App\Models\Area;
use App\Models\Outlet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tagging Map (role master): peta semua outlet, tandai & pindahkan titik lokasi.
 * Data peta diambil lewat JSON (field ringan saja), simpan lokasi lewat PATCH (JSON).
 */
class TaggingMapController extends Controller
{
    /** Nilai filter status order tambahan: EC = NOO + ROO. */
    public const FILTER_EC = 'ec';

    public function index(Request $request): View
    {
        return view('master.tagging-map.index', [
            'filters'     => $this->filters($request, defaultAktif: 'aktif')
                + ['q' => trim(mb_substr((string) $request->query('q', ''), 0, 100))],
            'areaOptions' => self::areaOptions(),
        ]);
    }

    /**
     * Opsi <x-searchable-select> filter Area: "Semua area" lalu semua area urut nama.
     *
     * @return array<string, string>
     */
    public static function areaOptions(): array
    {
        return ['' => 'Semua area'] + Area::orderBy('name')->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, int $id) => [(string) $id => $name])
            ->all();
    }

    /**
     * Outlet untuk peta (yang sudah & belum punya titik lokasi). Filter: area, status, aktif.
     * Pencarian teks dilakukan di browser atas data ini.
     */
    public function outlets(Request $request): JsonResponse
    {
        $filters = $this->filters($request);

        $outlets = Outlet::query()
            ->select(['id', 'code', 'name', 'area_id', 'order_status', 'owner_name', 'phone', 'address', 'latitude', 'longitude', 'is_active'])
            ->with('area:id,name')
            ->when($filters['area'] !== '', fn (Builder $q) => $q->inArea($filters['area']))
            ->when($filters['status'] === self::FILTER_EC, fn (Builder $q) => $q->effectiveCall())
            ->when(in_array($filters['status'], OutletOrderStatus::values(), true),
                fn (Builder $q) => $q->where('order_status', $filters['status']))
            ->when($filters['aktif'] !== '', fn (Builder $q) => $q->where('is_active', $filters['aktif'] === 'aktif'))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $located = $outlets->filter(fn (Outlet $o) => $o->latitude !== null && $o->longitude !== null)->count();

        return response()->json([
            'data' => $outlets->map(fn (Outlet $o) => $this->present($o))->values(),
            'meta' => [
                'total'     => $outlets->count(),
                'located'   => $located,
                'unlocated' => $outlets->count() - $located,
            ],
        ]);
    }

    public function updateLocation(UpdateOutletLocationRequest $request, Outlet $outlet): JsonResponse
    {
        $outlet->forceFill([
            'latitude'            => round((float) $request->validated('latitude'), 7),
            'longitude'           => round((float) $request->validated('longitude'), 7),
            'location_updated_by' => $request->user()->id,
            'location_updated_at' => now(),
        ])->save();

        $outlet->loadMissing('area:id,name');

        return response()->json([
            'message' => "Lokasi {$outlet->name} tersimpan.",
            'data'    => $this->present($outlet),
        ]);
    }

    /**
     * Field yang boleh dikirim ke peta (dibatasi).
     *
     * @return array<string, mixed>
     */
    private function present(Outlet $o): array
    {
        return [
            'id'           => $o->id,
            'code'         => $o->code,
            'name'         => $o->name,
            'area'         => $o->area?->name,
            'order_status' => $o->order_status?->value,
            'owner_name'   => $o->owner_name,
            'phone'        => $o->phone,
            'address'      => $o->address,
            'latitude'     => $o->latitude === null ? null : (float) $o->latitude,
            'longitude'    => $o->longitude === null ? null : (float) $o->longitude,
            'is_active'    => (bool) $o->is_active,
            'url'          => route('master.outlets.show', $o),
        ];
    }

    /**
     * @return array{area: string, status: string, aktif: string}
     */
    private function filters(Request $request, string $defaultAktif = ''): array
    {
        $area   = (string) $request->query('area', '');
        $status = (string) $request->query('status', '');
        $aktif  = (string) $request->query('aktif', $defaultAktif);

        return [
            'area'   => ctype_digit($area) ? $area : '',
            'status' => in_array($status, [...OutletOrderStatus::values(), self::FILTER_EC], true) ? $status : '',
            'aktif'  => in_array($aktif, ['aktif', 'nonaktif'], true) ? $aktif : '',
        ];
    }
}
