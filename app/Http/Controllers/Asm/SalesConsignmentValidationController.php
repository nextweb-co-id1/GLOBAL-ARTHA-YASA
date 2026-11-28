<?php

namespace App\Http\Controllers\Asm;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovalLog;
use App\Models\ConsignmentDocument;
use App\Models\ConsignmentPayment;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use App\Services\ConsignmentService;
use App\Support\AsmScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Validasi ASM atas dokumen konsinyasi buatan Sales: Titip, Retur (ConsignmentDocument) dan
 * Pembayaran (ConsignmentPayment). Jenis "titip", "retur", "bayar" di kotak masuk Approval ASM
 * (AsmApprovalInboxService). Lapor tetap di Report Konsinyasi (ReportKonsinyasiController).
 *
 * Efek stok/tagihan sepenuhnya di ConsignmentService (validate/reject, validatePayment/rejectPayment).
 * Setiap keputusan dicatat di approval_logs (type 'sales_consignment' / 'sales_consignment_payment').
 *
 * Cakupan: dokumen di area ASM (AsmScope, sama dengan order/lapor) yang dibuat Sales. Lainnya -> 404.
 */
class SalesConsignmentValidationController extends Controller
{
    public const LOG_DOCUMENT = 'sales_consignment';

    public const LOG_PAYMENT = 'sales_consignment_payment';

    public function __construct(
        private readonly ConsignmentService $service,
        private readonly AsmApprovalInboxService $inbox,
    ) {}

    // ------------------------------------------------------------------
    // Dokumen Titip / Retur
    // ------------------------------------------------------------------

    public function showDocument(Request $request, ConsignmentDocument $document): View|RedirectResponse
    {
        $this->ensureDocument($request->user(), $document);

        // Lapor diproses di Report Konsinyasi (punya bukti bayar & ringkasan pembayaran).
        if ($document->type === ConsignmentDocumentType::Lapor) {
            return redirect()->route('asm.report-konsinyasi.show', ['document' => $document->id] + $request->only('from'));
        }

        $document->load(ConsignmentDocument::DETAIL_RELATIONS);

        return view('asm.sales-consignments.show', [
            'document' => $document,
            'pending' => $document->status === ConsignmentStatus::MenungguValidasi,
            'logs' => $this->logs(self::LOG_DOCUMENT, $document),
            'fromApproval' => $request->query('from') === 'approval',
        ]);
    }

    public function validateDocument(Request $request, ConsignmentDocument $document): RedirectResponse
    {
        /** @var User $asm */
        $asm = $request->user();
        $this->ensureDocument($asm, $document, true);

        try {
            DB::transaction(function () use ($document, $asm) {
                $this->service->validate($document, $asm);
                $this->log(self::LOG_DOCUMENT, $document, ApprovalLog::APPROVED, null, $asm);
            });
        } catch (ValidationException $e) {
            return redirect()->route('asm.sales-consignments.show', $this->keepFrom($request, ['document' => $document->id]))
                ->withErrors($e->errors());
        }

        $this->inbox->forgetMenuCount($asm);
        $message = $document->type === ConsignmentDocumentType::Titip
            ? 'Titip divalidasi. Stok area berkurang dan stok konsinyasi outlet bertambah.'
            : 'Retur divalidasi. Stok konsinyasi outlet berkurang; barang baik kembali ke stok area.';

        return $this->back($request, route('asm.sales-consignments.show', $document))->with('success', $message);
    }

    public function rejectDocument(Request $request, ConsignmentDocument $document): RedirectResponse
    {
        /** @var User $asm */
        $asm = $request->user();
        $this->ensureDocument($asm, $document, true);
        $note = $this->validatedNote($request);

        try {
            DB::transaction(function () use ($document, $asm, $note) {
                $this->service->reject($document, $asm, $note);
                $this->log(self::LOG_DOCUMENT, $document, ApprovalLog::REJECTED, $note, $asm);
            });
        } catch (ValidationException $e) {
            return redirect()->route('asm.sales-consignments.show', $this->keepFrom($request, ['document' => $document->id]))
                ->withErrors($e->errors());
        }

        $this->inbox->forgetMenuCount($asm);

        return $this->back($request, route('asm.sales-consignments.show', $document))
            ->with('success', $document->type_label.' ditolak. Stok tidak berubah.');
    }

    // ------------------------------------------------------------------
    // Pembayaran
    // ------------------------------------------------------------------

    public function showPayment(Request $request, ConsignmentPayment $payment): View
    {
        $this->ensurePayment($request->user(), $payment);
        $payment->load(ConsignmentPayment::DETAIL_RELATIONS);

        return view('asm.sales-consignments.payment', [
            'payment' => $payment,
            'summary' => $payment->outlet ? $this->service->outletSummary($payment->outlet) : null,
            'pending' => $payment->status === ConsignmentStatus::MenungguValidasi,
            'logs' => $this->logs(self::LOG_PAYMENT, $payment),
            'fromApproval' => $request->query('from') === 'approval',
        ]);
    }

    public function validatePayment(Request $request, ConsignmentPayment $payment): RedirectResponse
    {
        /** @var User $asm */
        $asm = $request->user();
        $this->ensurePayment($asm, $payment);

        try {
            DB::transaction(function () use ($payment, $asm) {
                $this->service->validatePayment($payment, $asm);
                $this->log(self::LOG_PAYMENT, $payment, ApprovalLog::APPROVED, null, $asm);
            });
        } catch (ValidationException $e) {
            return redirect()->route('asm.sales-consignment-payments.show', $this->keepFrom($request, ['payment' => $payment->id]))
                ->withErrors($e->errors());
        }

        $this->inbox->forgetMenuCount($asm);

        return $this->back($request, route('asm.sales-consignment-payments.show', $payment))
            ->with('success', 'Pembayaran divalidasi. Tagihan outlet berkurang.');
    }

    public function rejectPayment(Request $request, ConsignmentPayment $payment): RedirectResponse
    {
        /** @var User $asm */
        $asm = $request->user();
        $this->ensurePayment($asm, $payment);
        $note = $this->validatedNote($request);

        try {
            DB::transaction(function () use ($payment, $asm, $note) {
                $this->service->rejectPayment($payment, $asm, $note);
                $this->log(self::LOG_PAYMENT, $payment, ApprovalLog::REJECTED, $note, $asm);
            });
        } catch (ValidationException $e) {
            return redirect()->route('asm.sales-consignment-payments.show', $this->keepFrom($request, ['payment' => $payment->id]))
                ->withErrors($e->errors());
        }

        $this->inbox->forgetMenuCount($asm);

        return $this->back($request, route('asm.sales-consignment-payments.show', $payment))
            ->with('success', 'Pembayaran ditolak. Tagihan tidak berubah.');
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

    /** Dokumen di area ASM, dibuat Sales. $decision: hanya titip/retur (lapor lewat Report Konsinyasi). */
    private function ensureDocument(User $asm, ConsignmentDocument $document, bool $decision = false): void
    {
        AsmScope::for($asm)->ensureArea($document->area_id);
        abort_unless($this->createdBySales($document->creator), 404);

        if ($decision) {
            abort_if($document->type === ConsignmentDocumentType::Lapor, 404);
        }
    }

    private function ensurePayment(User $asm, ConsignmentPayment $payment): void
    {
        AsmScope::for($asm)->ensureArea($payment->area_id);
        abort_unless($this->createdBySales($payment->creator), 404);
    }

    private function createdBySales(?User $creator): bool
    {
        return $creator !== null && $creator->role === User::ROLE_SALES;
    }

    private function validatedNote(Request $request): string
    {
        return (string) $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ], [
            'note.required' => 'Alasan penolakan wajib diisi.',
            'note.max' => 'Alasan maksimal 500 karakter.',
        ])['note'];
    }

    private function log(string $type, Model $subject, string $action, ?string $note, User $asm): void
    {
        $note = $note === null ? null : trim($note);

        ApprovalLog::create([
            'type' => $type,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'action' => $action,
            'note' => $note === '' ? null : $note,
            'actor_id' => $asm->id,
        ]);
    }

    /** @return Collection<int, ApprovalLog> */
    private function logs(string $type, Model $subject): Collection
    {
        return ApprovalLog::query()
            ->where('type', $type)
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->with('actor:id,name')
            ->latest('created_at')
            ->orderByDesc('id')
            ->get();
    }

    /** Setelah keputusan: kembali ke kotak masuk Approval bila datang dari sana. */
    private function back(Request $request, string $detailUrl): RedirectResponse
    {
        return redirect($request->query('from') === 'approval' ? route('asm.approval.index') : $detailUrl);
    }

    /** @param  array<string, int>  $params */
    private function keepFrom(Request $request, array $params): array
    {
        return $request->query('from') === 'approval' ? $params + ['from' => 'approval'] : $params;
    }
}
