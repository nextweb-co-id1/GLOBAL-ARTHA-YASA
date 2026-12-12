<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\ReplyMessageRequest;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\User;
use App\Policies\MessageThreadPolicy;
use App\Services\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pesan (Sales): menerima & membalas info/instruksi dari Master (Message Box, asm_id = Sales ini).
 * Sales tidak memulai percakapan dan tidak menutupnya. Percakapan / lampiran orang lain -> 404.
 */
class MessageController extends Controller
{
    public const PER_PAGE = 20;

    public function __construct(private readonly MessageService $messages)
    {
    }

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $threads = MessageThread::query()->visibleTo($user)
            ->withUnreadFor($user)
            ->with(['creator:id,name', 'latestMessage.user:id,name,role'])
            ->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view('sales.messages.index', [
            'threads' => $threads,
            'unread' => $this->messages->unreadCountFor($user),
        ]);
    }

    public function show(Request $request, MessageThread $thread): View
    {
        abort_unless(app(MessageThreadPolicy::class)->view($request->user(), $thread), 404);
        $user = $request->user();
        $thread->load(['creator:id,name', 'closer:id,name', 'messages.user:id,name,role', 'messages.attachments']);
        $this->messages->markRead($thread, $user);

        return view('sales.messages.show', ['thread' => $thread, 'viewer' => $user]);
    }

    public function reply(ReplyMessageRequest $request, MessageThread $thread): RedirectResponse
    {
        abort_unless(app(MessageThreadPolicy::class)->view($request->user(), $thread), 404);
        if (! $thread->isOpen()) {
            return redirect()->route('sales.messages.show', $thread)->with('error', 'Percakapan ini sudah selesai dan tidak bisa dibalas.');
        }

        try {
            $this->messages->reply($thread, $request->user(), $request->body(), $request->uploadedFiles());
        } catch (ValidationException $e) {
            return redirect()->route('sales.messages.show', $thread)->withErrors($e->errors())->withInput();
        }

        return redirect()->to(route('sales.messages.show', $thread).'#pesan-terbaru');
    }

    public function attachment(Request $request, MessageAttachment $attachment): StreamedResponse
    {
        $attachment->loadMissing('message.thread');
        abort_unless(app(MessageThreadPolicy::class)->viewAttachment($request->user(), $attachment), 404);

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
}
