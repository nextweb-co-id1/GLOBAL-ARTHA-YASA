<?php

namespace App\Services;

use App\Enums\MessageCategory;
use App\Enums\ThreadStatus;
use App\Models\MessageThread;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Daftar halaman Message Box (master). Satu query daftar (+ eager load); keadaan "menunggu balasan",
 * "belum dibaca" dan jumlah pesan belum dibaca dihitung di SQL (tanpa N+1).
 *
 * Filter (query string): q (subjek, isi pesan, nama ASM/Sales), asm, kategori, status (terbuka/selesai,
 * kosong = semua), belum_dibaca=1. Tambahan dari link lain: keadaan, terkait (alias:id).
 */
class MessageInboxService
{
    /** Sama dengan halaman Master lain (List Outlet). */
    public const PER_PAGE = 10;

    public const STATUSES = ['terbuka' => 'Terbuka', 'selesai' => 'Selesai'];

    /** Filter tambahan dari link (mis. kartu dashboard). */
    public const STATES = [
        'belum_dibaca' => 'Belum dibaca',
        'menunggu_anda' => 'Menunggu balasan Anda',
        'menunggu_asm' => 'Menunggu balasan ASM',
    ];

    public function __construct(
        private readonly MessageService $messages,
        private readonly MessageRelatedResolver $related,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{q: string, status: string, category: string, asm: ?int, unread: bool, state: string, related: ?array{alias: string, id: int}}
     */
    public function filters(array $query, Collection $asms): array
    {
        $get = fn (string $key) => is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        $status = $get('status');
        $category = $get('kategori');
        $asm = $get('asm');
        $state = $get('keadaan');

        $related = null;
        if (preg_match('/^([a-z_]+):(\d+)$/', $get('terkait'), $m) && $this->related->allowed($m[1])) {
            $related = ['alias' => $m[1], 'id' => (int) $m[2]];
        }

        return [
            'q' => mb_substr($get('q'), 0, 100),
            'status' => array_key_exists($status, self::STATUSES) ? $status : '',
            'category' => in_array($category, MessageCategory::values(), true) ? $category : '',
            'asm' => ctype_digit($asm) && $asms->contains('id', (int) $asm) ? (int) $asm : null,
            'unread' => in_array($get('belum_dibaca'), ['1', 'on', 'true'], true) || $state === 'belum_dibaca',
            'state' => array_key_exists($state, self::STATES) && $state !== 'belum_dibaca' ? $state : '',
            'related' => $related,
        ];
    }

    /** Ada filter aktif (untuk link "Hapus filter" & empty state). */
    public static function hasFilters(array $filters): bool
    {
        return $filters['q'] !== '' || $filters['status'] !== '' || $filters['category'] !== ''
            || $filters['asm'] !== null || $filters['unread'] || $filters['state'] !== '' || $filters['related'] !== null;
    }

    /** Jumlah filter aktif untuk tombol "Filter" mobile. */
    public static function activeCount(array $filters): int
    {
        return count(array_filter([
            $filters['q'] !== '', $filters['status'] !== '', $filters['category'] !== '', $filters['asm'] !== null,
            $filters['unread'], $filters['state'] !== '', $filters['related'] !== null,
        ]));
    }

    /** Urut pesan terakhir terbaru. Paginator (bukan Collection), query string ikut di link halaman. */
    public function paginate(User $viewer, array $filters, ?string $path = null): LengthAwarePaginator
    {
        $paginator = $this->filtered($viewer, $filters)
            ->withLastSender()
            ->withUnreadFor($viewer)
            ->withUnreadCountFor($viewer)
            ->with([
                'asm' => fn ($q) => $q->select('id', 'name', 'username', 'role', 'area_id', 'is_active', 'approval_status', 'deleted_at'),
                'asm.area:id,name',
                'asm.activeAreas:areas.id,areas.name',
                'latestMessage.user:id,name,role',
                'latestMessage.attachments:id,message_id',
            ])
            ->orderByDesc('message_threads.last_message_at')
            ->orderByDesc('message_threads.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return $path ? $paginator->withPath($path) : $paginator;
    }

    /** Jumlah tanpa filter apa pun (untuk "Menampilkan X dari Y"). */
    public function total(User $viewer): int
    {
        return MessageThread::query()->visibleTo($viewer)->count();
    }

    private function filtered(User $viewer, array $filters): Builder
    {
        $q = $filters['q'];
        $like = '%'.addcslashes($q, '%_\\').'%';
        $related = $filters['related'] ? $this->related->resolve($filters['related']['alias'], $filters['related']['id']) : null;

        return MessageThread::query()
            ->visibleTo($viewer)
            ->when($filters['status'] === 'terbuka', fn (Builder $b) => $b->where('message_threads.status', ThreadStatus::Open->value))
            ->when($filters['status'] === 'selesai', fn (Builder $b) => $b->where('message_threads.status', ThreadStatus::Closed->value))
            ->when($filters['category'] !== '', fn (Builder $b) => $b->where('message_threads.category', $filters['category']))
            ->when($filters['asm'] !== null, fn (Builder $b) => $b->where('message_threads.asm_id', $filters['asm']))
            ->when($filters['unread'], fn (Builder $b) => $b->unreadFor($viewer))
            ->when($filters['state'] === 'menunggu_anda', fn (Builder $b) => $b->waitingFor($viewer->isMaster() ? 'master' : 'asm'))
            ->when($filters['state'] === 'menunggu_asm', fn (Builder $b) => $b->waitingFor('asm'))
            ->when($filters['related'] !== null, fn (Builder $b) => $related
                ? $b->where('message_threads.related_type', $related->getMorphClass())->where('message_threads.related_id', $related->getKey())
                : $b->whereRaw('1 = 0'))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('message_threads.subject', 'like', $like)
                ->orWhereHas('messages', fn (Builder $m) => $m->where('body', 'like', $like))
                ->orWhereHas('asm', fn (Builder $u) => $u->where('name', 'like', $like))));
    }

    /**
     * @return array{unread: int, waiting_me: int, waiting_asm: int, closed_month: int}
     */
    public function stats(User $viewer): array
    {
        $monthStart = CarbonImmutable::now('Asia/Jakarta')->startOfMonth()->utc();
        $base = fn () => MessageThread::query()->visibleTo($viewer);

        return [
            'unread' => $this->messages->unreadCountFor($viewer),
            'waiting_me' => $base()->waitingFor($viewer->isMaster() ? 'master' : 'asm')->count(),
            'waiting_asm' => $base()->waitingFor('asm')->count(),
            'closed_month' => $base()->where('status', ThreadStatus::Closed->value)->where('closed_at', '>=', $monthStart)->count(),
        ];
    }

    /**
     * ASM untuk filter: ASM operasional + ASM yang pernah punya percakapan.
     *
     * @return Collection<int, User>
     */
    public function asmOptions(): Collection
    {
        return User::withTrashed()
            ->whereIn('role', [User::ROLE_ASM, User::ROLE_SALES])
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $o) => $o->where('is_active', true)->where('approval_status', User::APPROVAL_APPROVED)->whereNull('deleted_at'))
                ->orWhereIn('id', MessageThread::query()->select('asm_id')))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * ASM aktif untuk form Pesan Baru, dengan area yang dipegang (area akun / rotasi aktif).
     *
     * @return Collection<int, array{id: int, name: string, area: ?string}>
     */
    public function recipientOptions(): Collection
    {
        // ASM dulu, lalu Sales (menu Pesan panel Sales). 'role' untuk label di form.
        return User::query()->operational()
            ->whereIn('role', [User::ROLE_ASM, User::ROLE_SALES])
            ->with(['area:id,name', 'activeAreas:areas.id,areas.name'])
            ->orderByRaw("CASE role WHEN 'asm' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'name', 'area_id', 'role'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'area' => self::areaOf($u), 'role' => $u->roleLabel()]);
    }

    /** Area ASM: area rotasi aktif, atau area akun. */
    public static function areaOf(?User $asm): ?string
    {
        if (! $asm) {
            return null;
        }
        $rotation = $asm->relationLoaded('activeAreas') ? $asm->activeAreas->pluck('name')->unique()->implode(', ') : '';

        return $rotation !== '' ? $rotation : $asm->area?->name;
    }
}
