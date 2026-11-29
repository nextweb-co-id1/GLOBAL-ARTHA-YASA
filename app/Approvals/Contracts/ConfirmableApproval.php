<?php

namespace App\Approvals\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * Opsional untuk ApprovalHandler: persetujuan yang butuh konfirmasi tambahan dari master
 * (mis. data sudah berubah sejak diajukan). Bila approvalWarning() mengembalikan teks dan
 * master belum mencentang konfirmasi, ApprovalInboxService::decide() menolak persetujuan
 * dengan ApprovalConfirmationRequiredException (tidak ada data yang berubah).
 */
interface ConfirmableApproval
{
    /**
     * Peringatan yang wajib dikonfirmasi sebelum menyetujui, atau null bila tidak perlu.
     * Dipanggil di halaman tinjau dan lagi di dalam transaksi keputusan (setelah lock).
     */
    public function approvalWarning(Model $model): ?string;
}
