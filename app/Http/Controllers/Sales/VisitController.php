<?php

namespace App\Http\Controllers\Sales;

use App\Enums\DailyTaskStatus;
use App\Enums\OutletOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Master\VisitController as MasterVisitController;
use App\Http\Requests\Visit\CheckInVisitRequest;
use App\Http\Requests\Visit\FinishVisitRequest;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\User;
use App\Models\Visit;
use App\Services\VisitService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Check-In & Visit Outlet (role Sales). Cermin Asm\VisitController; logika inti di VisitService.
 *
 * - Outlet yang boleh dikunjungi = outlet aktif di area kerja hari ini (User::currentArea()).
 *   Outlet di luar area / nonaktif -> 404.
 * - Semua aksi & detail: hanya kunjungan milik sendiri (lainnya -> 404).
 * - Check-in dari task dijadwalkan hari ini -> task berjalan; selesai -> task selesai (VisitService).
 */
class VisitController extends Controller
{
    public const NO_AREA_MESSAGE = 'Anda belum punya area kerja hari ini. Hubungi ASM atau Master.';

    /** Order & konsinyasi dari kunjungan (partial sales.visits._orders). */
    public const ORDERS_RELATION = 'orders:id,visit_id,created_by,number,total,status';

    public const CONSIGNMENT_RELATION = 'consignmentDocuments:id,visit_id,created_by,number,type,total,status,document_date';

    public const CONSIGNMENT_PAYMENT_RELATION = 'consignmentPayments:id,visit_id,created_by,number,amount,status';

    public function __construct(private readonly VisitService $service)
    {
    }

    /** Kunjungan hari ini. */
    public function index(Request $request): View
    {
        $user = $request->user();
        $active = $this->service->activeVisitFor($user)?->load(
            'outlet:id,code,name,address,deleted_at', 'task:id,sequence,notes',
            self::ORDERS_RELATION, self::CONSIGNMENT_RELATION, self::CONSIGNMENT_PAYMENT_RELATION,
        );

        $visits = Visit::query()
            ->where('user_id', $user->id)
            ->onDay()
            ->with('outlet:id,code,name,deleted_at')
            ->orderByDesc('check_in_at')
            ->get();

        $pendingTasks = DailyTask::query()->forSales($user->id)->onDate(DailyTask::today())
            ->where('status', DailyTaskStatus::Dijadwalkan->value)->count();

        return view('sales.visits.index', [
            'active'       => $active,
            'visits'       => $visits,
            'hasAreas'     => $user->currentArea() !== null,
            'pendingTasks' => $pendingTasks,
            'today'        => CarbonImmutable::now(Visit::TIMEZONE)->locale('id')->isoFormat('dddd, D MMMM YYYY'),
        ]);
    }

    /** Pilih outlet di area kerja (diurutkan dari yang terdekat bila lokasi diizinkan). */
    public function start(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($redirect = $this->guardStart($user)) {
            return $redirect;
        }

        $planned = DailyTask::query()->forSales($user->id)->onDate(DailyTask::today())
            ->where('status', DailyTaskStatus::Dijadwalkan->value)->pluck('sequence', 'outlet_id');

        $outlets = $this->service->visitableOutlets($user)
            ->with('area:id,name')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'address', 'latitude', 'longitude', 'order_status', 'area_id'])
            ->map(fn (Outlet $o) => [
                'id'          => $o->id,
                'code'        => $o->code,
                'name'        => $o->name,
                'address'     => Str::limit((string) $o->address, 70),
                'area'        => $o->area?->name,
                'lat'         => $o->latitude !== null ? (float) $o->latitude : null,
                'lng'         => $o->longitude !== null ? (float) $o->longitude : null,
                'statusLabel' => $o->order_status_label,
                'statusClass' => $o->order_status?->textClass() ?? OutletOrderStatus::BelumOrder->textClass(),
                'planned'     => $planned->has($o->id),
                'url'         => route('sales.visits.check-in', $o),
            ])->values();

        return view('sales.visits.start', ['outlets' => $outlets]);
    }

    /** Halaman check-in satu outlet. */
    public function checkInForm(Request $request, Outlet $outlet): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->service->canVisit($user, $outlet), 404);
        if ($redirect = $this->guardStart($user)) {
            return $redirect;
        }

        $outlet->loadMissing('area:id,name');

        return view('sales.visits.check-in', [
            'outlet' => $outlet,
            'task'   => $this->service->plannedTask($user, $outlet),
            'config' => [
                'outlet'      => $outlet->latitude !== null && $outlet->longitude !== null
                    ? ['lat' => (float) $outlet->latitude, 'lng' => (float) $outlet->longitude] : null,
                'maxDistance' => VisitService::maxDistance(),
                'maxAccuracy' => VisitService::maxAccuracy(),
                'allowNoLocation' => (bool) config('visits.allow_without_outlet_location', true),
                'allowOutside' => (bool) config('visits.allow_outside_radius', false),
                'photoMaxWidth' => (int) config('visits.photo_max_width', 1280),
                'photoQuality' => (float) config('visits.photo_quality', 0.8),
            ],
        ]);
    }

    public function checkIn(CheckInVisitRequest $request, Outlet $outlet): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->service->canVisit($user, $outlet), 404);

        $visit = $this->service->checkIn(
            $user,
            $outlet,
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude'),
            (float) $request->validated('accuracy'),
            $request->file('photo'),
        );

        return redirect()->route('sales.visits.index')
            ->with('success', "Check-in di {$outlet->name} berhasil pukul ".Visit::clock($visit->check_in_at).'.');
    }

    /** Form laporan (hanya kunjungan berjalan milik sendiri). */
    public function report(Request $request, Visit $visit): View|RedirectResponse
    {
        $this->ensureOwner($request->user(), $visit);
        if (! $visit->isRunning()) {
            return redirect()->route('sales.visits.show', $visit)->with('error', 'Kunjungan ini sudah tidak berjalan.');
        }

        $visit->load('outlet:id,code,name,address,deleted_at', 'task:id,sequence,notes',
            self::ORDERS_RELATION, self::CONSIGNMENT_RELATION, self::CONSIGNMENT_PAYMENT_RELATION);

        return view('sales.visits.report', [
            'visit'  => $visit,
            'config' => [
                'photoMaxWidth' => (int) config('visits.photo_max_width', 1280),
                'photoQuality'  => (float) config('visits.photo_quality', 0.8),
                'maxPhotos'     => (int) config('visits.max_extra_photos', 3),
            ],
        ]);
    }

    public function finish(FinishVisitRequest $request, Visit $visit): RedirectResponse
    {
        $this->ensureOwner($request->user(), $visit);

        $lat = $request->validated('latitude');
        $lng = $request->validated('longitude');
        $visit = $this->service->finish(
            $visit,
            $request->validated('result'),
            $request->validated('notes'),
            $request->file('photos', []),
            $lat === null ? null : (float) $lat,
            $lng === null ? null : (float) $lng,
        );

        return redirect()->route('sales.visits.index')
            ->with('success', 'Kunjungan ke '.$visit->outlet?->name.' selesai ('.$visit->duration_label.').');
    }

    public function cancel(Request $request, Visit $visit): RedirectResponse
    {
        $this->ensureOwner($request->user(), $visit);

        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:255']],
            ['reason.required' => 'Alasan pembatalan wajib diisi.', 'reason.max' => 'Alasan maksimal 255 karakter.'],
        );

        $this->service->cancel($visit, $data['reason']);

        return redirect()->route('sales.visits.index')->with('success', 'Kunjungan ke '.$visit->outlet?->name.' dibatalkan.');
    }

    /** Detail: hanya kunjungan milik sendiri (VisitPolicy::view; role lain tidak sampai ke route ini). */
    public function show(Request $request, Visit $visit): View
    {
        $user = $request->user();
        abort_unless((int) $visit->user_id === (int) $user->id && Gate::forUser($user)->allows('view', $visit), 404);

        $visit->load(MasterVisitController::DETAIL_RELATIONS);

        return view('sales.visits.show', ['visit' => $visit]);
    }

    // ------------------------------------------------------------------

    private function guardStart(User $user): ?RedirectResponse
    {
        if ($user->currentArea() === null) {
            return redirect()->route('sales.visits.index')->with('error', self::NO_AREA_MESSAGE);
        }
        if ($this->service->activeVisitFor($user)) {
            return redirect()->route('sales.visits.index')->with('error', 'Masih ada kunjungan yang berjalan. Selesaikan atau batalkan dulu.');
        }

        return null;
    }

    private function ensureOwner(User $user, Visit $visit): void
    {
        abort_unless(Gate::forUser($user)->allows('update', $visit), 404);
    }
}
