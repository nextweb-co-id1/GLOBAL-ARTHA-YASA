<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\DailyTask;
use App\Services\DailyTaskSummaryService;
use App\Services\VisitService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daily Task per Area (role master): pantau task kunjungan harian yang dibuat ASM.
 * READ-ONLY: hanya index & show. Tidak ada route tulis untuk master (POST/PUT/DELETE -> 405/404).
 * Pembuatan task oleh ASM (Mapping Task), check-in oleh Sales/ASM (VisitService).
 */
class DailyTaskController extends Controller
{
    public const PER_PAGE = 15;

    public function __construct(private readonly DailyTaskSummaryService $service)
    {
    }

    public function index(Request $request): View
    {
        $filters = $this->service->filters($request->query());
        $options = $this->service->options($filters);

        // Sales yang bukan bagian dari area terpilih diabaikan (pilihan Sales ikut area).
        if ($filters['sales'] !== '' && ! array_key_exists($filters['sales'], $options['sales'])) {
            $filters['sales'] = '';
        }

        $tasks = $this->service->listQuery($filters)
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('master.daily-tasks.index', [
            'tasks'      => $tasks,
            'filters'    => $filters,
            'options'    => $options,
            'stats'      => $this->service->stats($filters),
            'perSales'   => $this->service->perSales($filters),
            'dateNav'    => $this->service->dateNav($filters),
            'totalTasks' => DailyTask::count(),
        ]);
    }

    public function show(DailyTask $task): View
    {
        $task->load([
            'area:id,name',
            'outlet:id,code,name,address,area_id,latitude,longitude,is_active,deleted_at',
            'sales:id,name,username,is_active,deleted_at',
            'asm:id,name,username,deleted_at',
            'creator:id,name,deleted_at',
            'visit.photos',
        ]);

        $visit = $task->visit;
        $outlet = $task->outlet;
        $hasOutletPoint = $outlet && $outlet->latitude !== null && $outlet->longitude !== null;
        $hasCheckInPoint = $visit && $visit->check_in_latitude !== null && $visit->check_in_longitude !== null;

        // Jarak tersimpan saat check-in; bila kosong tapi kedua titik ada, hitung ulang.
        $distance = $visit?->check_in_distance;
        if ($distance === null && $hasOutletPoint && $hasCheckInPoint) {
            $distance = VisitService::distanceMeters($visit->check_in_latitude, $visit->check_in_longitude, (float) $outlet->latitude, (float) $outlet->longitude);
        }

        return view('master.daily-tasks.show', [
            'task'     => $task,
            'visit'    => $visit,
            'distance' => $distance,
            'map'      => [
                'outlet' => $hasOutletPoint ? ['lat' => (float) $outlet->latitude, 'lng' => (float) $outlet->longitude] : null,
                'outletName' => $outlet?->name,
                'checkIn' => $hasCheckInPoint ? ['lat' => $visit->check_in_latitude, 'lng' => $visit->check_in_longitude] : null,
                'maxDistance' => VisitService::maxDistance(),
            ],
            'backUrl'  => $this->backUrl(),
        ]);
    }

    /** Kembali ke daftar dengan filter sebelumnya bila datang dari sana. */
    private function backUrl(): string
    {
        $index = route('master.daily-tasks.index');
        $previous = url()->previous();

        return strtok($previous, '?') === $index ? $previous : $index;
    }
}
