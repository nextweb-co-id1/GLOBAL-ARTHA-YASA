<?php

namespace App\Http\Controllers\Asm;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\StoreLeaveRequestRequest;
use App\Models\LeaveRequest;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Pengajuan cuti/sakit/izin milik ASM. Disetujui oleh Master (muncul di Approval Master).
 */
class LeaveRequestController extends Controller
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Daftar pengajuan milik ASM yang login (cuti/izin + perubahan outlet).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        
        // Filter
        $filters = $this->parseFilters($request->query());
        
        // Jika filter kategori 'outlet', hanya tampilkan perubahan outlet
        if ($filters['category'] === 'outlet') {
            $outletChanges = \App\Models\OutletChangeRequest::query()
                ->where('submitted_by', $user->id)
                ->with(['outlet:id,name', 'decider:id,name'])
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['year'] !== null, fn ($q) => $q->whereYear('created_at', $filters['year']))
                ->orderByDesc('created_at')
                ->paginate(20)
                ->withQueryString();
            
            $items = $outletChanges;
        }
        // Jika filter kategori 'leave', hanya tampilkan cuti/izin
        elseif ($filters['category'] === 'leave') {
            $query = LeaveRequest::query()
                ->where('user_id', $user->id)
                ->with('approver:id,name')
                ->when($filters['type'] !== '', fn ($q) => $q->where('type', $filters['type']))
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['year'] !== null, fn ($q) => $q->whereYear('start_date', $filters['year']))
                ->orderByDesc('created_at');
            
            $items = $query->paginate(20)->withQueryString();
        }
        // Tanpa filter kategori: gabungkan keduanya
        else {
            $leaveRequests = LeaveRequest::query()
                ->where('user_id', $user->id)
                ->with('approver:id,name')
                ->when($filters['type'] !== '', fn ($q) => $q->where('type', $filters['type']))
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['year'] !== null, fn ($q) => $q->whereYear('start_date', $filters['year']))
                ->get()
                ->map(fn ($lr) => [
                    'id' => $lr->id,
                    'type' => 'leave',
                    'type_label' => $lr->type->label(),
                    'type_class' => $lr->type->textClass(),
                    'date' => $lr->start_date,
                    'date_label' => $this->formatDateRange($lr->start_date, $lr->end_date),
                    'detail' => 'Alasan: ' . \Illuminate\Support\Str::limit($lr->reason, 50),
                    'status' => $lr->status,
                    'status_label' => $lr->status->label(),
                    'status_class' => $lr->status->textClass(),
                    'route' => route('asm.pengajuan.show', $lr),
                    'created_at' => $lr->created_at,
                ]);
            
            $outletChanges = \App\Models\OutletChangeRequest::query()
                ->where('submitted_by', $user->id)
                ->with(['outlet:id,name', 'decider:id,name'])
                ->when($filters['status'] !== '', fn ($q) => $q->where('status', $filters['status']))
                ->when($filters['year'] !== null, fn ($q) => $q->whereYear('created_at', $filters['year']))
                ->get()
                ->map(fn ($oc) => [
                    'id' => $oc->id,
                    'type' => 'outlet_change',
                    'type_label' => 'Perubahan Outlet',
                    'type_class' => 'text-purple-700 dark:text-purple-400',
                    'date' => $oc->created_at,
                    'date_label' => $oc->created_at->setTimezone(self::TZ)->locale('id')->isoFormat('D MMM YYYY HH:mm'),
                    'detail' => ($oc->outlet?->name ?? '-') . ' · ' . count($oc->changeSet()) . ' perubahan',
                    'status' => $oc->status,
                    'status_label' => $oc->status->label(),
                    'status_class' => $oc->status->textClass(),
                    'route' => route('asm.pengajuan.outlet.show', $oc),
                    'created_at' => $oc->created_at,
                ]);
            
            $allItems = $leaveRequests->concat($outletChanges)->sortByDesc('created_at')->values();
            
            // Manual paginate
            $page = max(1, (int) $request->query('page', 1));
            $perPage = 20;
            $offset = ($page - 1) * $perPage;
            $paginatedItems = $allItems->slice($offset, $perPage);
            
            $items = new \Illuminate\Pagination\LengthAwarePaginator(
                $paginatedItems,
                $allItems->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }
        
        // Hitung stats
        $currentYear = CarbonImmutable::now(self::TZ)->year;
        // leave_requests memakai user_id; outlet_change_requests memakai submitted_by + RequestStatus.
        $outletCount = fn (RequestStatus $status) => \App\Models\OutletChangeRequest::where('submitted_by', $user->id)
            ->where('status', $status->value)->count();
        $stats = [
            'pending' => LeaveRequest::where('user_id', $user->id)->where('status', LeaveStatus::Pending)->count()
                + $outletCount(RequestStatus::Pending),
            'approved' => LeaveRequest::where('user_id', $user->id)->where('status', LeaveStatus::Approved)->count()
                + $outletCount(RequestStatus::Approved),
            'rejected' => LeaveRequest::where('user_id', $user->id)->where('status', LeaveStatus::Rejected)->count()
                + $outletCount(RequestStatus::Rejected),
            'total_days' => $this->calculateApprovedDays($user->id, $currentYear),
        ];
        
        // Tahun untuk filter (dari kedua sumber)
        $leaveYears = LeaveRequest::where('user_id', $user->id)
            ->get(['start_date'])
            ->pluck('start_date')
            ->map(fn ($date) => $date->year);
        $outletYears = \App\Models\OutletChangeRequest::where('submitted_by', $user->id)
            ->get(['created_at'])
            ->pluck('created_at')
            ->map(fn ($date) => $date->year);
        $years = $leaveYears->concat($outletYears)->unique()->sort()->values();
        
        return view('asm.leave-requests.index', compact('items', 'filters', 'stats', 'years'));
    }
    
    /**
     * Format date range untuk tampilan.
     */
    private function formatDateRange(\DateTimeInterface $start, \DateTimeInterface $end): string
    {
        $s = CarbonImmutable::instance($start)->setTimezone(self::TZ)->locale('id')->isoFormat('D MMM YYYY');
        $e = CarbonImmutable::instance($end)->setTimezone(self::TZ)->locale('id')->isoFormat('D MMM YYYY');
        
        return $s === $e ? $s : "$s – $e";
    }

    /**
     * Form pengajuan baru.
     */
    public function create(): View
    {
        return view('asm.leave-requests.create');
    }

    /**
     * Simpan pengajuan baru.
     */
    public function store(StoreLeaveRequestRequest $request): RedirectResponse
    {
        $data = $request->validated();
        
        // Simpan lampiran jika ada
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('leave_attachments', 'private');
        }
        
        $data['user_id'] = $request->user()->id;
        $data['status'] = LeaveStatus::Pending;
        
        $leave = LeaveRequest::create($data);
        
        return redirect()->route('asm.pengajuan.show', $leave)
            ->with('success', 'Pengajuan berhasil dibuat dan menunggu persetujuan Master.');
    }

    /**
     * Detail pengajuan. Hanya milik sendiri.
     */
    public function show(Request $request, LeaveRequest $leave): View
    {
        // Pastikan pengajuan milik user yang login
        abort_unless($leave->user_id === $request->user()->id, 404);
        
        $leave->load('approver:id,name');
        
        // Hitung jumlah hari
        $dates = CarbonPeriod::create($leave->start_date->toDateString(), $leave->end_date->toDateString());
        $workDays = 0;
        $totalDays = 0;
        foreach ($dates as $date) {
            $totalDays++;
            if (AttendanceStatusService::isWorkDay($date->toDateString())) {
                $workDays++;
            }
        }
        
        return view('asm.leave-requests.show', compact('leave', 'workDays', 'totalDays'));
    }

    /**
     * Batalkan pengajuan (hanya jika masih pending).
     */
    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        // Pastikan pengajuan milik user yang login
        abort_unless($leave->user_id === $request->user()->id, 404);
        
        // Hanya bisa dibatalkan jika masih pending
        if ($leave->status !== LeaveStatus::Pending) {
            return redirect()->route('asm.pengajuan.show', $leave)
                ->with('error', 'Pengajuan tidak dapat dibatalkan karena sudah diproses.');
        }
        
        DB::transaction(function () use ($leave) {
            $leave->update([
                'status' => LeaveStatus::Cancelled,
                'cancelled_at' => now(),
            ]);
        });
        
        return redirect()->route('asm.pengajuan.index')
            ->with('success', 'Pengajuan berhasil dibatalkan.');
    }

    /**
     * Parse filter dari query string.
     *
     * @return array{type: string, status: string, year: ?int, category: string}
     */
    private function parseFilters(array $query): array
    {
        $type = is_scalar($query['type'] ?? null) ? trim((string) $query['type']) : '';
        $status = is_scalar($query['status'] ?? null) ? trim((string) $query['status']) : '';
        $year = is_numeric($query['year'] ?? null) ? (int) $query['year'] : null;
        $category = is_scalar($query['category'] ?? null) ? trim((string) $query['category']) : '';
        
        return [
            'type' => in_array($type, LeaveType::values(), true) ? $type : '',
            'status' => in_array($status, LeaveStatus::values(), true) ? $status : '',
            'year' => $year,
            'category' => in_array($category, ['leave', 'outlet'], true) ? $category : '',
        ];
    }

    /**
     * Hitung total hari kerja cuti yang disetujui dalam satu tahun.
     */
    private function calculateApprovedDays(int $userId, int $year): int
    {
        $leaves = LeaveRequest::query()
            ->where('user_id', $userId)
            ->where('status', LeaveStatus::Approved)
            ->where('type', LeaveType::Cuti)
            ->where(function ($q) use ($year) {
                $q->whereYear('start_date', $year)
                  ->orWhereYear('end_date', $year);
            })
            ->get();
        
        $totalDays = 0;
        foreach ($leaves as $leave) {
            $dates = CarbonPeriod::create(
                max($leave->start_date->toDateString(), "$year-01-01"),
                min($leave->end_date->toDateString(), "$year-12-31")
            );
            foreach ($dates as $date) {
                if (AttendanceStatusService::isWorkDay($date->toDateString())) {
                    $totalDays++;
                }
            }
        }
        
        return $totalDays;
    }
}
