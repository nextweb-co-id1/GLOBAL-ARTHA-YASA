<?php

namespace App\Services;

use App\Approvals\ApprovalAlreadyDecidedException;
use App\Approvals\ApprovalConfirmationRequiredException;
use App\Approvals\ApprovalItem;
use App\Approvals\Contracts\ApprovalHandler;
use App\Approvals\Contracts\ConfirmableApproval;
use App\Models\ApprovalLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Kotak masuk Approval (role master): menggabungkan pengajuan dari semua handler di
 * config/approvals.php, menghitung jumlah per jenis/status, dan menjalankan keputusan.
 *
 * Paginasi manual: tiap handler hanya mengambil (halaman x PER_PAGE) baris teratas,
 * lalu digabung, diurutkan, dan dipotong. Urutan: menunggu terlama dulu; riwayat
 * (sudah diputuskan) terbaru dulu; "Semua" = menunggu lalu riwayat.
 */
class ApprovalInboxService
{
    public const PER_PAGE = 20;

    public const MENU_CACHE_KEY = 'approvals.pending_count';

    public const RECENT_DAYS = 30;

    /** Filter status: value => label. */
    public const STATUSES = [
        'menunggu' => 'Menunggu',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'semua' => 'Semua',
    ];

    /** @var array<string, ApprovalHandler>|null */
    private ?array $handlers = null;

    // =========================================================================
    // HANDLER
    // =========================================================================

    /** @return array<string, ApprovalHandler> key => handler, urut sesuai config */
    public function handlers(): array
    {
        if ($this->handlers === null) {
            $this->handlers = [];
            foreach ((array) config('approvals.handlers', []) as $class) {
                $handler = app($class);
                if (! $handler instanceof ApprovalHandler) {
                    throw new InvalidArgumentException("{$class} harus meng-implement ApprovalHandler.");
                }
                $this->handlers[$handler->key()] = $handler;
            }
        }

        return $this->handlers;
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->handlers());
    }

    /** @throws NotFoundHttpException jenis tidak dikenal */
    public function handler(string $type): ApprovalHandler
    {
        return $this->handlers()[$type] ?? throw new NotFoundHttpException('Jenis pengajuan tidak dikenal.');
    }

    // =========================================================================
    // FILTER & DAFTAR
    // =========================================================================

    /**
     * @param  array<string, mixed>  $query
     * @param  Collection<int, \App\Models\Area>  $areas
     * @return array{status: string, type: string, area: ?int, q: string, page: int}
     */
    public function filters(array $query, Collection $areas): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $status = $get('status');
        $type = $get('jenis');
        $area = $get('area');
        $page = $get('page');

        return [
            'status' => array_key_exists($status, self::STATUSES) ? $status : 'menunggu',
            'type' => $this->has($type) ? $type : '',
            'area' => ctype_digit($area) && $areas->contains('id', (int) $area) ? (int) $area : null,
            'q' => mb_substr($get('q'), 0, 100),
            'page' => ctype_digit($page) && (int) $page > 0 ? (int) $page : 1,
        ];
    }

    /**
     * @param  array{status: string, type: string, area: ?int, q: string, page: int}  $filters
     * @return LengthAwarePaginator<int, ApprovalItem>
     */
    public function paginate(array $filters, ?string $path = null): LengthAwarePaginator
    {
        $handlers = $filters['type'] !== '' ? [$this->handler($filters['type'])] : array_values($this->handlers());
        $need = $filters['page'] * self::PER_PAGE;
        $wantPending = in_array($filters['status'], ['menunggu', 'semua'], true);
        $wantHistory = $filters['status'] !== 'menunggu';
        $handlerFilters = [
            'area' => $filters['area'],
            'q' => $filters['q'],
            'status' => match ($filters['status']) {
                'disetujui' => ApprovalItem::APPROVED,
                'ditolak' => ApprovalItem::REJECTED,
                default => null,
            },
        ];

        [$pending, $pendingTotal] = $wantPending
            ? $this->collect($handlers, fn (ApprovalHandler $h) => $h->pendingQuery($handlerFilters), $need, asc: true)
            : [collect(), 0];
        [$history, $historyTotal] = $wantHistory
            ? $this->collect($handlers, fn (ApprovalHandler $h) => $h->historyQuery($handlerFilters), $need, asc: false)
            : [collect(), 0];

        $items = $pending->concat($history)
            ->slice(($filters['page'] - 1) * self::PER_PAGE, self::PER_PAGE)
            ->values();

        return new LengthAwarePaginator($items, $pendingTotal + $historyTotal, self::PER_PAGE, $filters['page'], [
            'path' => $path ?? LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Ambil maksimal $limit baris teratas dari tiap handler, gabung, urutkan.
     *
     * @param  list<ApprovalHandler>  $handlers
     * @return array{0: Collection<int, ApprovalItem>, 1: int}
     */
    private function collect(array $handlers, \Closure $query, int $limit, bool $asc): array
    {
        $items = collect();
        $total = 0;

        foreach ($handlers as $handler) {
            $total += $query($handler)->toBase()->getCountForPagination();
            $items = $items->concat($query($handler)->limit($limit)->get()->map(fn (Model $m) => $handler->toItem($m)));
        }

        $direction = $asc ? 1 : -1;
        $items = $items->sort(function (ApprovalItem $a, ApprovalItem $b) use ($direction) {
            return $direction * ($a->sortTime()->getTimestamp() <=> $b->sortTime()->getTimestamp())
                ?: strcmp($a->type, $b->type)
                ?: $direction * ($a->id <=> $b->id);
        })->values();

        return [$items, $total];
    }

    /**
     * Jumlah pengajuan menunggu per jenis (tanpa filter).
     *
     * @return array<string, int>
     */
    public function pendingCounts(): array
    {
        return array_map(fn (ApprovalHandler $h) => $h->pendingQuery()->toBase()->getCountForPagination(), $this->handlers());
    }

    /** Jumlah pengajuan pada satu status filter, tanpa filter lain (untuk "Menampilkan X dari Y"). */
    public function statusTotal(string $status): int
    {
        $historyStatus = match ($status) {
            'disetujui' => ApprovalItem::APPROVED,
            'ditolak' => ApprovalItem::REJECTED,
            default => null,
        };
        $total = 0;
        foreach ($this->handlers() as $handler) {
            if (in_array($status, ['menunggu', 'semua'], true)) {
                $total += $handler->pendingQuery()->toBase()->getCountForPagination();
            }
            if ($status !== 'menunggu') {
                $total += $handler->historyQuery(['status' => $historyStatus])->toBase()->getCountForPagination();
            }
        }

        return $total;
    }

    // =========================================================================
    // STATISTIK
    // =========================================================================

    /**
     * @return array{pending: int, oldest_days: ?int, approved: int, rejected: int, avg_days: ?float}
     */
    public function stats(): array
    {
        $now = CarbonImmutable::now();
        $oldest = null;
        foreach ($this->handlers() as $handler) {
            $first = $handler->pendingQuery()->setEagerLoads([])->first();
            if ($first) {
                $at = $handler->submittedAt($first);
                $oldest = $oldest === null || $at->lt($oldest) ? $at : $oldest;
            }
        }

        $since = $now->subDays(self::RECENT_DAYS);
        $types = array_keys($this->handlers());
        $actions = ApprovalLog::query()
            ->whereIn('type', $types)
            ->where('created_at', '>=', $since)
            ->selectRaw('action, COUNT(*) as total')
            ->groupBy('action')
            ->pluck('total', 'action');

        // Rata-rata waktu keputusan (30 hari terakhir): dari waktu pengajuan s.d. log keputusan.
        $durations = ApprovalLog::query()
            ->whereIn('type', $types)
            ->where('created_at', '>=', $since)
            ->with('subject')
            ->latest('created_at')
            ->limit(500)
            ->get()
            ->map(function (ApprovalLog $log) {
                if (! $log->subject || ! $this->has($log->type)) {
                    return null;
                }
                $submitted = $this->handler($log->type)->submittedAt($log->subject);

                return max(0, $submitted->diffInSeconds($log->created_at, false)) / 86400;
            })
            ->filter(fn ($v) => $v !== null);

        return [
            'pending' => array_sum($this->pendingCounts()),
            'oldest_days' => $oldest ? (int) floor($oldest->diffInDays($now)) : null,
            'approved' => (int) ($actions[ApprovalLog::APPROVED] ?? 0),
            'rejected' => (int) ($actions[ApprovalLog::REJECTED] ?? 0),
            'avg_days' => $durations->isEmpty() ? null : round($durations->avg(), 1),
        ];
    }

    // =========================================================================
    // MENU SIDEBAR
    // =========================================================================

    /** Jumlah pengajuan menunggu untuk menu sidebar (cache singkat). */
    public function menuCount(): int
    {
        return (int) Cache::remember(self::MENU_CACHE_KEY, (int) config('approvals.menu_count_ttl', 60),
            fn () => array_sum($this->pendingCounts()));
    }

    public function forgetMenuCount(): void
    {
        Cache::forget(self::MENU_CACHE_KEY);
    }

    // =========================================================================
    // TINJAU & KEPUTUSAN
    // =========================================================================

    /** @throws ModelNotFoundException */
    public function find(string $type, int|string $id): Model
    {
        $handler = $this->handler($type);

        return $handler->query()->with($handler->with())->findOrFail($id);
    }

    /** @return Collection<int, ApprovalLog> */
    public function logs(string $type, Model $subject): Collection
    {
        return ApprovalLog::query()
            ->where('type', $type)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->with('actor:id,name,role')
            ->latest('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Setujui / tolak satu pengajuan. Transaksi + lock baris, status harus masih menunggu,
     * lalu audit log. Mengembalikan id pengajuan menunggu berikutnya (jenis sama) atau null.
     *
     * @param  'approved'|'rejected'  $action
     * @param  bool  $confirmed  master sudah mencentang konfirmasi peringatan (ConfirmableApproval)
     *
     * @throws ApprovalAlreadyDecidedException
     * @throws ApprovalConfirmationRequiredException peringatan handler belum dikonfirmasi
     * @throws \App\Approvals\ApprovalException keputusan ditolak handler (mis. data sudah dihapus)
     * @throws ModelNotFoundException
     */
    public function decide(string $type, int|string $id, User $by, string $action, ?string $note = null, bool $confirmed = false): ?int
    {
        $handler = $this->handler($type);

        if ($action === ApprovalLog::REJECTED && mb_strlen(trim((string) $note)) < 5) {
            throw new InvalidArgumentException('Catatan penolakan wajib diisi (minimal 5 karakter).');
        }

        DB::transaction(function () use ($handler, $type, $id, $by, $action, $note, $confirmed) {
            $model = $handler->query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! $handler->isPending($model)) {
                throw new ApprovalAlreadyDecidedException;
            }

            if ($action === ApprovalLog::APPROVED && ! $confirmed && $handler instanceof ConfirmableApproval
                && ($warning = $handler->approvalWarning($model)) !== null) {
                throw new ApprovalConfirmationRequiredException($warning);
            }

            $action === ApprovalLog::APPROVED
                ? $handler->approve($model, $by)
                : $handler->reject($model, $by, trim((string) $note));

            ApprovalLog::create([
                'type' => $type,
                'subject_type' => $model->getMorphClass(),
                'subject_id' => $model->getKey(),
                'action' => $action,
                'note' => filled($note) ? trim((string) $note) : null,
                'actor_id' => $by->id,
            ]);
        });

        $this->forgetMenuCount();

        $next = $handler->pendingQuery()->setEagerLoads([])->limit(2)->get()
            ->first(fn (Model $m) => (string) $m->getKey() !== (string) $id);

        return $next?->getKey();
    }
}
