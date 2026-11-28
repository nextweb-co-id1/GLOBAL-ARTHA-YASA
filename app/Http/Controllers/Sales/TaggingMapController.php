<?php

namespace App\Http\Controllers\Sales;

use App\Enums\OutletOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\OutletChangeRequestService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tagging Map (Sales): peta outlet di area kerja hari ini. Memakai komponen peta master
 * (resources/js/maps/outlet-map.js).
 *  - Outlet BELUM punya titik  -> titik langsung disimpan (penandaan pertama di lapangan).
 *  - Outlet SUDAH punya titik  -> pindah titik = pengajuan perubahan data outlet (approval Master),
 *    titik di peta tetap sampai disetujui.
 */
class TaggingMapController extends Controller
{
    public function index(Request $request): View
    {
        return view('sales.tagging-map.index', [
            'areaName' => $request->user()->currentArea()?->name,
        ]);
    }

    public function outlets(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $area = $user->currentArea();
        $status = (string) $request->query('status', '');

        $outlets = Outlet::query()
            ->select(['id', 'code', 'name', 'area_id', 'order_status', 'owner_name', 'phone', 'address', 'latitude', 'longitude', 'is_active'])
            ->with('area:id,name')
            ->when($area, fn (Builder $q) => $q->inArea($area->id), fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->where('is_active', true)
            ->when($status === 'ec', fn (Builder $q) => $q->effectiveCall())
            ->when(in_array($status, OutletOrderStatus::values(), true), fn (Builder $q) => $q->where('order_status', $status))
            ->orderBy('name')->orderBy('id')
            ->get();

        return response()->json(['data' => $outlets->map(fn (Outlet $o) => $this->present($o))->values()]);
    }

    public function updateLocation(Request $request, Outlet $outlet, OutletChangeRequestService $changes): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($outlet->is_active && (int) $outlet->area_id === (int) $user->currentArea()?->id, 404);

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $lat = round((float) $data['latitude'], 7);
        $lng = round((float) $data['longitude'], 7);

        if ($outlet->latitude === null || $outlet->longitude === null) {
            $outlet->forceFill([
                'latitude' => $lat,
                'longitude' => $lng,
                'location_updated_by' => $user->id,
                'location_updated_at' => now(),
            ])->save();

            return response()->json([
                'message' => "Lokasi {$outlet->name} tersimpan.",
                'data' => $this->present($outlet->loadMissing('area:id,name')),
            ]);
        }

        if (OutletChangeRequest::query()->pending()->where('outlet_id', $outlet->id)->exists()) {
            throw ValidationException::withMessages(['latitude' => 'Masih ada pengajuan perubahan outlet ini yang menunggu approval Master.']);
        }

        $changes->submit($outlet, ['latitude' => $lat, 'longitude' => $lng], 'Koreksi titik lokasi lewat Tagging Map (Sales).', $user);
        app(ApprovalInboxService::class)->forgetMenuCount();

        return response()->json([
            'message' => 'Pengajuan pindah titik dikirim ke Master. Titik berubah setelah disetujui.',
            'data' => $this->present($outlet->loadMissing('area:id,name')),
        ]);
    }

    /** @return array<string, mixed> format sama dengan Master\TaggingMapController */
    private function present(Outlet $o): array
    {
        return [
            'id' => $o->id,
            'code' => $o->code,
            'name' => $o->name,
            'area' => $o->area?->name,
            'order_status' => $o->order_status?->value,
            'owner_name' => $o->owner_name,
            'phone' => $o->phone,
            'address' => $o->address,
            'latitude' => $o->latitude === null ? null : (float) $o->latitude,
            'longitude' => $o->longitude === null ? null : (float) $o->longitude,
            'is_active' => (bool) $o->is_active,
            'url' => route('sales.outlets.show', $o),
        ];
    }
}
