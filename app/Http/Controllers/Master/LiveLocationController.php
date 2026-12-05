<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\User;
use App\Services\LiveLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tagging Map > Sharelive Pengguna (role master): lokasi terakhir semua ASM & Sales aktif.
 * Halaman memuat data lewat JSON dan menyegarkannya otomatis (polling).
 */
class LiveLocationController extends Controller
{
    /** Interval auto-refresh di browser (detik). */
    public const REFRESH_SECONDS = 60;

    public function __construct(private readonly LiveLocationService $service) {}

    public function index(Request $request): View
    {
        return view('master.tagging-map.live', [
            'filters' => $this->filters($request),
            'areaOptions' => TaggingMapController::areaOptions(),
            'roleOptions' => array_intersect_key(User::ROLES, array_flip(LiveLocationService::ROLES)),
            'periodOptions' => LiveLocationService::PERIODS,
            'refreshSeconds' => self::REFRESH_SECONDS,
            'activeMinutes' => LiveLocationService::ACTIVE_MINUTES,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->filters($request);

        $rows = $this->service->locations(
            $filters['periode'],
            $filters['role'] !== '' ? $filters['role'] : null,
            $filters['area'] !== '' ? (int) $filters['area'] : null,
        );

        return response()->json([
            'data' => $rows,
            'meta' => [
                'generated_at' => now()->timezone(LiveLocationService::TIMEZONE)->toIso8601String(),
                'periode' => $filters['periode'],
                'total' => $rows->count(),
                'located' => $rows->where('has_location', true)->count(),
                'in_visit' => $rows->where('in_visit', true)->count(),
                'active' => $rows->where('status', LiveLocationService::STATUS_ACTIVE)->count(),
                'active_minutes' => LiveLocationService::ACTIVE_MINUTES,
            ],
        ]);
    }

    /**
     * @return array{q: string, role: string, area: string, periode: string}
     */
    private function filters(Request $request): array
    {
        $role = (string) $request->query('role', '');
        $area = (string) $request->query('area', '');
        $periode = (string) $request->query('periode', LiveLocationService::PERIOD_TODAY);

        return [
            'q' => trim(mb_substr((string) $request->query('q', ''), 0, 100)),
            'role' => in_array($role, LiveLocationService::ROLES, true) ? $role : '',
            'area' => ctype_digit($area) ? $area : '',
            'periode' => array_key_exists($periode, LiveLocationService::PERIODS) ? $periode : LiveLocationService::PERIOD_TODAY,
        ];
    }
}
