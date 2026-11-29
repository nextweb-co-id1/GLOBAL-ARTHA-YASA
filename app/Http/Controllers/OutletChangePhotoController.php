<?php

namespace App\Http\Controllers;

use App\Models\OutletChangeRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Foto baru yang diajukan di pengajuan perubahan outlet (disk privat).
 * Boleh dilihat master dan pengaju sendiri; lainnya -> 403.
 */
class OutletChangePhotoController extends Controller
{
    public function show(Request $request, OutletChangeRequest $changeRequest): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->isMaster() || $changeRequest->submitted_by === $user->id, 403);

        $disk = Storage::disk(OutletChangeRequest::photoDisk());
        $path = $changeRequest->photo_path;
        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, basename($path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
