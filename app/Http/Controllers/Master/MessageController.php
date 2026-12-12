<?php

namespace App\Http\Controllers\Master;

use App\Enums\MessageCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ReplyMessageRequest;
use App\Http\Requests\Master\StoreMessageRequest;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\User;
use App\Policies\MessageThreadPolicy;
use App\Services\MessageInboxService;
use App\Services\MessageRelatedResolver;
use App\Services\MessageService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Message Box internal (role master): percakapan tiket dengan ASM (dan Sales). Polling ringan, tanpa websocket.
 *
 * Tata letak dua kolom (desktop): daftar percakapan kiri, isi percakapan kanan. index = daftar + "Pilih
 * percakapan"; show = daftar + isi (mobile: hanya isi, dengan tombol kembali ke daftar). Filter daftar
 * (query string) ikut terbawa saat membuka percakapan, membalas, menandai selesai, dan membuka kembali.
 * Akses per percakapan lewat MessageThreadPolicy.
 */
class MessageController extends Controller
{
    /** Parameter query string daftar yang dibawa antar halaman. */
    private const LIST_KEYS = ['q', 'asm', 'kategori', 'status', 'belum_dibaca', 'keadaan', 'terkait', 'page'];

    public function __construct(
        private readonly MessageService $messages,
        private readonly MessageInboxService $inbox,
        private readonly MessageRelatedResolver $related,
    ) {}

    public function index(Request $request): View
    {
        return view('master.messages.index', $this->listData($request));
    }

    /** Prefill lewat query: asm_id, category, subject, related_type, related_id. */
    public function create(Request $request): View
    {
        $alias = $request->query('related_type');
        $related = is_string($alias) ? $this->related->resolve($alias, $request->query('related_id')) : null;
        $category = (string) $request->query('category', '');

        return view('master.messages.create', [
            'recipients' => $this->inbox->recipientOptions(),
            'categories' => MessageCategory::options(),
            'prefill' => [
                'asm_id' => ctype_digit((string) $request->query('asm_id')) ? (int) $request->query('asm_id') : null,
                'category' => MessageCategory::tryFrom($category)?->value ?? '',
                'subject' => mb_substr((string) $request->query('subject', ''), 0, 150),
                'related_type' => $related ? $alias : null,
                'related_id' => $related?->getKey(),
            ],
            'relatedInfo' => $this->related->describe($related),
        ]);
    }

    public function store(StoreMessageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $thread = $this->messages->startThread(
            $request->user(),
            User::query()->findOrFail($data['asm_id']),
            $data['subject'],
            $data['category'],
            $request->body(),
            $request->uploadedFiles(),
            $this->related->resolve($data['related_type'] ?? null, $data['related_id'] ?? null),
        );

        return redirect()->route('master.messages.show', $thread)->with('success', 'Pesan terkirim.');
    }

    public function show(Request $request, MessageThread $thread): View
    {
        Gate::authorize('view', $thread);
        $viewer = $request->user();

        $thread->load([
            'asm' => fn ($q) => $q->select('id', 'name', 'username', 'role', 'area_id', 'is_active', 'approval_status', 'deleted_at'),
            'asm.area:id,name',
            'asm.activeAreas:areas.id,areas.name',
            'creator:id,name',
            'closer:id,name',
            'messages.user:id,name,role',
            'messages.attachments',
            'related',
        ]);
        // Tandai dibaca SEBELUM daftar & sidebar dihitung, supaya angka belum dibaca ikut berkurang.
        $this->messages->markRead($thread, $viewer);

        return view('master.messages.show', $this->listData($request) + [
            'thread' => $thread,
            'viewer' => $viewer,
            'asmArea' => MessageInboxService::areaOf($thread->asm),
            'relatedInfo' => $this->related->describe($thread->related),
            'canReply' => $thread->isOpen() && $thread->participantIsActive(),
        ]);
    }

    public function reply(ReplyMessageRequest $request, MessageThread $thread): RedirectResponse
    {
        Gate::authorize('view', $thread);
        $back = route('master.messages.show', [$thread] + $this->listQuery($request));

        if (! $thread->isOpen()) {
            return redirect()->to($back)->with('error', 'Percakapan ini sudah selesai. Buka kembali untuk membalas.');
        }
        if (! $thread->participantIsActive()) {
            return redirect()->to($back)->with('error', MessageThread::INACTIVE_TEXT);
        }

        try {
            $this->messages->reply($thread, $request->user(), $request->body(), $request->uploadedFiles());
        } catch (ValidationException $e) {
            return redirect()->to($back)->withErrors($e->errors())->withInput();
        }

        return redirect()->to($back.'#pesan-terbaru');
    }

    public function close(Request $request, MessageThread $thread): RedirectResponse
    {
        Gate::authorize('close', $thread);
        $this->messages->close($thread, $request->user());

        return redirect()->route('master.messages.show', [$thread] + $this->listQuery($request))->with('success', 'Percakapan ditandai selesai.');
    }

    public function reopen(Request $request, MessageThread $thread): RedirectResponse
    {
        Gate::authorize('close', $thread);
        $this->messages->reopen($thread, $request->user());

        return redirect()->route('master.messages.show', [$thread] + $this->listQuery($request))->with('success', 'Percakapan dibuka kembali.');
    }

    /** Pesan setelah id tertentu (polling 15 detik), sekaligus markRead. */
    public function poll(Request $request, MessageThread $thread): JsonResponse
    {
        Gate::authorize('view', $thread);
        $after = ctype_digit((string) $request->query('after')) ? (int) $request->query('after') : 0;
        $viewer = $request->user();

        $new = $thread->messages()
            ->where('id', '>', $after)
            ->with(['user:id,name,role', 'attachments'])
            ->limit(100)
            ->get();

        if ($new->isNotEmpty()) {
            $this->messages->markRead($thread, $viewer);
        }

        return response()->json([
            'status' => $thread->status->value,
            'messages' => $new->map(fn (Message $m) => [
                'id' => $m->id,
                'day' => self::dayKey($m),
                'day_label' => self::dayLabel($m->created_at),
                'html' => view('master.messages._message', ['message' => $m, 'thread' => $thread, 'viewer' => $viewer])->render(),
            ])->values(),
        ]);
    }

    /** Lihat (inline) / unduh (?unduh=1) lampiran: hanya peserta percakapan. */
    public function attachment(Request $request, MessageAttachment $attachment): StreamedResponse
    {
        $attachment->loadMissing('message.thread');
        abort_unless(app(MessageThreadPolicy::class)->viewAttachment($request->user(), $attachment), 403);

        $disk = Storage::disk(MessageAttachment::DISK);
        abort_unless($disk->exists($attachment->path), 404);

        $headers = ['Content-Type' => $attachment->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=600'];

        return $request->boolean('unduh')
            ? $disk->download($attachment->path, $attachment->original_name, $headers)
            : $disk->response($attachment->path, $attachment->original_name, $headers);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        return response()->json(['count' => $this->messages->unreadCountFor($request->user())]);
    }

    // ------------------------------------------------------------------

    /** Data daftar percakapan (kolom kiri) + filter. */
    private function listData(Request $request): array
    {
        $viewer = $request->user();
        $asms = $this->inbox->asmOptions();
        $filters = $this->inbox->filters($request->query(), $asms);
        $relatedModel = $filters['related'] ? $this->related->resolve($filters['related']['alias'], $filters['related']['id']) : null;

        return [
            'filters' => $filters,
            // Link halaman tetap di URL saat ini (index atau percakapan yang sedang dibuka).
            'threads' => $this->inbox->paginate($viewer, $filters, $request->url()),
            'total' => $this->inbox->total($viewer),
            'unreadTotal' => $this->messages->unreadCountFor($viewer),
            'listQuery' => $this->listQuery($request),
            'asmOptions' => $asms->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->trashed() || ! $u->is_active ? ' (nonaktif)' : '')])->all(),
            'statuses' => MessageInboxService::STATUSES,
            'categories' => MessageCategory::options(),
            'listRelatedInfo' => $relatedModel ? $this->related->describe($relatedModel) : null,
        ];
    }

    /** @return array<string, string> filter daftar dari query string saat ini (untuk dibawa ke link/redirect). */
    private function listQuery(Request $request): array
    {
        return collect($request->query())
            ->only(self::LIST_KEYS)
            ->filter(fn ($v) => is_scalar($v) && trim((string) $v) !== '')
            ->map(fn ($v) => (string) $v)
            ->all();
    }

    /** Waktu relatif di daftar: "Baru saja", "5 menit lalu", "3 jam lalu"; lebih dari 1 hari: "12 Nov 2026". */
    public static function relativeTime(?\DateTimeInterface $at): string
    {
        if (! $at) {
            return '';
        }
        $local = CarbonImmutable::instance($at)->timezone('Asia/Jakarta');
        $now = CarbonImmutable::now('Asia/Jakarta');
        $minutes = (int) floor(max(0, $now->getTimestamp() - $local->getTimestamp()) / 60);

        return match (true) {
            $minutes < 1 => 'Baru saja',
            $minutes < 60 => $minutes.' menit lalu',
            $minutes < 1440 => intdiv($minutes, 60).' jam lalu',
            default => $local->locale('id')->isoFormat('D MMM YYYY'),
        };
    }

    public static function dayKey(Message $message): string
    {
        return CarbonImmutable::instance($message->created_at)->timezone('Asia/Jakarta')->toDateString();
    }

    /** "Hari ini", "Kemarin", "12 Nov 2026". */
    public static function dayLabel(\DateTimeInterface $at): string
    {
        $day = CarbonImmutable::instance($at)->timezone('Asia/Jakarta')->startOfDay();
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();

        return match (true) {
            $day->equalTo($today) => 'Hari ini',
            $day->equalTo($today->subDay()) => 'Kemarin',
            default => $day->locale('id')->isoFormat('D MMM YYYY'),
        };
    }

    /** Waktu ringkas di daftar: "10.24" (hari ini), "Kemarin", "12 Nov" (tahun ini), "12 Nov 2025". */
    public static function shortTime(?\DateTimeInterface $at): string
    {
        if (! $at) {
            return '';
        }
        $local = CarbonImmutable::instance($at)->timezone('Asia/Jakarta')->locale('id');
        $today = CarbonImmutable::now('Asia/Jakarta');

        return match (true) {
            $local->isSameDay($today) => $local->format('H.i'),
            $local->isSameDay($today->subDay()) => 'Kemarin',
            $local->isSameYear($today) => $local->isoFormat('D MMM'),
            default => $local->isoFormat('D MMM YYYY'),
        };
    }
}
