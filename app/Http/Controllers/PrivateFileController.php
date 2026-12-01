<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve file dari disk private dengan pemeriksaan hak akses per file.
 *
 * Saat ini disk private hanya menyimpan lampiran pengajuan cuti/sakit/izin (leave_attachments/).
 * File hanya boleh dibuka oleh: pemilik pengajuan, Master (pemutus pengajuan ASM), atau ASM atasan
 * Sales pemilik pengajuan. File lain / tanpa pemilik yang dikenal -> 404 (tidak membocorkan keberadaan).
 */
class PrivateFileController extends Controller
{
    public function show(Request $request): StreamedResponse
    {
        $path = $request->query('path');
        $user = $request->user();

        abort_unless($user && filled($path) && is_string($path), 404);
        abort_if(str_contains($path, '..') || str_starts_with($path, '/') || str_contains($path, '\\'), 404);

        // Pemilik file: lampiran cuti/sakit/izin, atau bukti terlambat absensi.
        $owner = LeaveRequest::query()->with('user')->where('attachment_path', $path)->first()?->user
            ?? Attendance::query()->with('user')->where('late_proof_path', $path)->first()?->user;
        abort_unless($owner && $this->canView($user, $owner), 404);

        $disk = Storage::disk('private');
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    /** Boleh dibuka oleh pemilik, Master, atau ASM atasan pemilik. */
    private function canView(User $user, User $owner): bool
    {
        if ((int) $owner->id === (int) $user->id || $user->isMaster()) {
            return true;
        }

        return $user->isAsm() && (int) $owner->asm_id === (int) $user->id;
    }
}
