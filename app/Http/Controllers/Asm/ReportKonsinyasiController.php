<?php

namespace App\Http\Controllers\Asm;

use App\Enums\ConsignmentDocumentType;
use App\Enums\ConsignmentStatus;
use App\Http\Controllers\Controller;
use App\Models\ConsignmentDocument;
use App\Models\User;
use App\Services\ConsignmentService;
use App\Support\AsmScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Report Konsinyasi ASM: daftar, detail, persetujuan, dan penolakan dokumen Lapor.
 * ASM bisa melihat semua laporan di areanya (termasuk milik Sales, belum ada di fase ini).
 * Laporan buatan ASM langsung disetujui saat dibuat.
 */
class ReportKonsinyasiController extends Controller
{
    public function __construct(
        private readonly ConsignmentService $service,
        private readonly \App\Services\AsmApprovalInboxService $approvalInbox,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $areas = AsmScope::for($user)->areaIds();

        // Filters
        $status = $request->input('status', 'menunggu_validasi');
        $search = $request->input('search');
        $dateStart = $request->input('date_start');
        $dateEnd = $request->input('date_end');
        $createdBy = $request->input('created_by');

        // Base query
        $query = ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)
            ->forArea($areas)
            ->with(['outlet:id,code,name', 'creator:id,name'])
            ->latest('document_date')
            ->latest('id');

        // Apply filters
        if ($status && $status !== 'semua') {
            $query->status(ConsignmentStatus::tryFrom($status) ?? ConsignmentStatus::MenungguValidasi);
        }

        if ($search) {
            $query->search($search);
        }

        if ($dateStart) {
            $query->inPeriod($dateStart, null);
        }

        if ($dateEnd) {
            $query->inPeriod(null, $dateEnd);
        }

        if ($createdBy) {
            $query->createdBy($createdBy);
        }

        $reports = $query->paginate(20)->withQueryString();

        // Summary cards
        $summary = ConsignmentDocument::query()
            ->type(ConsignmentDocumentType::Lapor)
            ->forArea($areas)
            ->select(
                DB::raw('COUNT(CASE WHEN status = \'menunggu_validasi\' THEN 1 END) as pending'),
                DB::raw('COALESCE(SUM(CASE WHEN status = \'tervalidasi\' THEN total ELSE 0 END), 0) as total_sold'),
                DB::raw('COALESCE(SUM(CASE WHEN status = \'tervalidasi\' THEN payment_amount ELSE 0 END), 0) as total_paid'),
                DB::raw('COUNT(CASE WHEN status = \'ditolak\' THEN 1 END) as rejected')
            )
            ->first();

        // Sales list for filter (all sales with area assignments in this ASM's areas)
        $sales = User::query()
            ->where('role', 'sales')
            ->whereHas('salesRotations', fn (Builder $q) => $q->whereIn('area_id', $areas))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('asm.report-konsinyasi.index', [
            'reports' => $reports,
            'summary' => [
                'pending' => (int) ($summary->pending ?? 0),
                'total_sold' => (int) ($summary->total_sold ?? 0),
                'total_paid' => (int) ($summary->total_paid ?? 0),
                'rejected' => (int) ($summary->rejected ?? 0),
            ],
            'filters' => compact('status', 'search', 'dateStart', 'dateEnd', 'createdBy'),
            'sales' => $sales,
        ]);
    }

    public function show(Request $request, ConsignmentDocument $document): View
    {
        $this->ensureDocument($request->user(), $document);

        $document->load(ConsignmentDocument::DETAIL_RELATIONS);

        return view('asm.report-konsinyasi.show', [
            'document' => $document,
        ]);
    }

    public function approve(Request $request, ConsignmentDocument $document): RedirectResponse
    {
        $user = $request->user();
        $this->ensureDocument($user, $document);

        try {
            $this->service->validate($document, $user);
            $this->approvalInbox->forgetMenuCount($user);

            $backRoute = $request->query('from') === 'approval'
                ? route('asm.approval.index')
                : route('asm.report-konsinyasi.show', $document);

            return redirect($backRoute)
                ->with('success', 'Laporan berhasil disetujui. Stok konsinyasi telah dikurangi'
                    .((int) $document->payment_amount > 0 ? ' dan pembayaran tercatat.' : '; total terjual menjadi piutang outlet (lunasi lewat Kasir).'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function reject(Request $request, ConsignmentDocument $document): RedirectResponse
    {
        $user = $request->user();
        $this->ensureDocument($user, $document);

        $request->validate([
            'note' => ['required', 'string', 'max:500'],
        ], [
            'note.required' => 'Alasan penolakan wajib diisi.',
            'note.max' => 'Alasan maksimal 500 karakter.',
        ]);

        try {
            $this->service->reject($document, $user, $request->input('note'));
            $this->approvalInbox->forgetMenuCount($user);

            $backRoute = $request->query('from') === 'approval'
                ? route('asm.approval.index')
                : route('asm.report-konsinyasi.show', $document);

            return redirect($backRoute)
                ->with('success', 'Laporan ditolak.');
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }
    }

    public function paymentProof(Request $request, ConsignmentDocument $document): StreamedResponse
    {
        $this->ensureDocument($request->user(), $document);

        if (!$document->payment_proof_path || !Storage::disk(ConsignmentService::disk())->exists($document->payment_proof_path)) {
            abort(404, 'Bukti pembayaran tidak ditemukan.');
        }

        return Storage::disk(ConsignmentService::disk())->response($document->payment_proof_path);
    }

    /**
     * Pastikan dokumen adalah Lapor di area ASM.
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    private function ensureDocument(User $user, ConsignmentDocument $document): void
    {
        $areas = AsmScope::for($user)->areaIds();

        if ($document->type !== ConsignmentDocumentType::Lapor || !in_array($document->area_id, $areas, true)) {
            abort(404);
        }
    }
}
