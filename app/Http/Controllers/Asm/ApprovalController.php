<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AsmApprovalInboxService;
use App\Support\AsmScope;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kotak masuk Approval (role ASM): daftar gabungan semua dokumen yang menunggu
 * persetujuan ASM di areanya.
 *
 * Proses setuju/tolak TIDAK di halaman ini. Tiap baris membuka halaman detail
 * masing-masing (Rekap Order, Report Konsinyasi, Validasi Titip/Retur/Pembayaran Sales,
 * Cuti Sales, Detail Absensi + verifikasi), aksi tetap di sana.
 *
 * Parameter ?from=approval dari halaman detail agar redirect setelah aksi
 * kembali ke sini (ditangani di masing-masing controller detail).
 */
class ApprovalController extends Controller
{
    public function __construct(private readonly AsmApprovalInboxService $inbox) {}

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $scope = AsmScope::for($user);
        $areaIds = $scope->areaIds();

        $filters = $this->inbox->filters($request->query());
        $counts = $this->inbox->countsByType($areaIds, $user);
        $items = $this->inbox->paginate($filters, $areaIds, route('asm.approval.index'), $user)->withQueryString();

        // Opsi Sales untuk filter: Sales operasional milik ASM ini
        $salesOptions = \App\Models\User::query()
            ->operational()
            ->where('role', User::ROLE_SALES)
            ->where('asm_id', $user->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('asm.approvals.index', [
            'filters' => $filters,
            'counts' => $counts,
            'items' => $items,
            'salesOptions' => $salesOptions,
            'hasAreas' => $scope->hasAreas(),
            'typeLabels' => AsmApprovalInboxService::TYPE_LABELS,
        ]);
    }
}
