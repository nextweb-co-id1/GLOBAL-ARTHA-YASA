<?php

namespace App\Http\Controllers\Master;

use App\Approvals\ApprovalException;
use App\Approvals\Contracts\ConfirmableApproval;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\RejectApprovalRequest;
use App\Models\ApprovalLog;
use App\Models\Area;
use App\Models\MessageThread;
use App\Services\ApprovalInboxService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kotak masuk Approval (role master). Jenis pengajuan berasal dari config/approvals.php;
 * {type} yang tidak dikenal -> 404 (lewat ApprovalInboxService::handler()).
 */
class ApprovalController extends Controller
{
    public function __construct(private readonly ApprovalInboxService $inbox) {}

    public function index(Request $request): View
    {
        $areas = Area::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $filters = $this->inbox->filters($request->query(), $areas);
        $items = $this->inbox->paginate($filters, route('master.approvals.index'))->withQueryString();

        return view('master.approvals.index', [
            'filters' => $filters,
            'areas' => $areas,
            'items' => $items,
            'handlers' => $this->inbox->handlers(),
            'pendingCounts' => $this->inbox->pendingCounts(),
            'statusTotal' => $this->inbox->statusTotal($filters['status']),
            'stats' => $this->inbox->stats(),
            'statuses' => ApprovalInboxService::STATUSES,
        ]);
    }

    public function show(string $type, string $id): View
    {
        $handler = $this->inbox->handler($type);
        $subject = $this->inbox->find($type, $id);

        return view('master.approvals.show', [
            'handler' => $handler,
            'subject' => $subject,
            'item' => $item = $handler->toItem($subject),
            'detail' => $handler->detailData($subject),
            // Peringatan yang wajib dicentang sebelum menyetujui (mis. data outlet sudah berubah).
            'approvalWarning' => $handler instanceof ConfirmableApproval && $handler->isPending($subject)
                ? $handler->approvalWarning($subject) : null,
            'logs' => $this->inbox->logs($type, $subject),
            'messaging' => $this->messaging($type, $subject, $handler->submitterUser($subject), $handler->label(), $item->summary),
        ]);
    }

    /**
     * Integrasi Message Box: percakapan terkait item ini dan tombol "Tanyakan ke ASM"
     * (hanya bila pengajunya ASM; mis. Sales baru dibuat ASM, cuti ASM, perubahan outlet oleh ASM).
     * Sudah ada percakapan terbuka untuk item yang sama -> tombol menuju percakapan itu.
     *
     * @return array{count: int, list_url: ?string, ask_url: ?string, ask_existing: bool}
     */
    private function messaging(string $type, \Illuminate\Database\Eloquent\Model $subject, ?\App\Models\User $submitter, string $label, string $summary): array
    {
        $threads = MessageThread::query()
            ->where('related_type', $subject->getMorphClass())
            ->where('related_id', $subject->getKey())
            ->orderByDesc('last_message_at')
            ->get(['id', 'status']);
        $open = $threads->first(fn (MessageThread $t) => $t->isOpen());
        $asm = $submitter && $submitter->isAsm() ? $submitter : null;

        $askUrl = null;
        if ($asm) {
            $askUrl = $open
                ? route('master.messages.show', $open->id)
                : route('master.messages.create', [
                    'asm_id' => $asm->id,
                    'category' => \App\Enums\MessageCategory::ApprovalTertahan->value,
                    'subject' => mb_substr("Pertanyaan: {$label} – {$summary}", 0, 150),
                    'related_type' => $type,
                    'related_id' => $subject->getKey(),
                ]);
        }

        return [
            'count' => $threads->count(),
            'list_url' => match ($threads->count()) {
                0 => null,
                1 => route('master.messages.show', $threads->first()->id),
                default => route('master.messages.index', ['terkait' => $type.':'.$subject->getKey()]),
            },
            'ask_url' => $askUrl,
            'ask_existing' => $open !== null,
        ];
    }

    public function approve(Request $request, string $type, string $id): RedirectResponse
    {
        return $this->decide($request, $type, $id, ApprovalLog::APPROVED, confirmed: $request->boolean('confirm'));
    }

    public function reject(RejectApprovalRequest $request, string $type, string $id): RedirectResponse
    {
        return $this->decide($request, $type, $id, ApprovalLog::REJECTED, $request->validated('note'));
    }

    private function decide(Request $request, string $type, string $id, string $action, ?string $note = null, bool $confirmed = false): RedirectResponse
    {
        $this->inbox->handler($type); // 404 bila jenis tidak dikenal

        try {
            $next = $this->inbox->decide($type, $id, $request->user(), $action, $note, $confirmed);
        } catch (ApprovalException $e) { // termasuk "sudah diputuskan sebelumnya"
            return redirect()->route('master.approvals.show', [$type, $id])->with('error', $e->getMessage());
        }

        $done = $action === ApprovalLog::APPROVED ? 'Pengajuan disetujui.' : 'Pengajuan ditolak.';

        return $next !== null
            ? redirect()->route('master.approvals.show', [$type, $next])->with('success', $done.' Lanjut ke pengajuan berikutnya.')
            : redirect()->route('master.approvals.index')->with('success', $done);
    }
}
