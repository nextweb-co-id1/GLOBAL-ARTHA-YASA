<?php

namespace App\Http\Controllers\Concerns;

use App\Http\Requests\UpdateOwnProfileRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman Profil Saya untuk panel Sales & Logistik (view bersama resources/views/profile/own.blade.php).
 * Ganti password & keluar dari perangkat lain dari ManagesOwnAccount. Tanpa hapus akun.
 */
trait EditsOwnProfile
{
    use ManagesOwnAccount;

    /** 'sales' | 'logistik' (prefix nama route & layout). */
    abstract protected function panel(): string;

    /** Teks area untuk kartu data kepegawaian. */
    abstract protected function areaLabel(Request $request): string;

    protected function profileRoute(): string
    {
        return $this->panel().'.profile.edit';
    }

    public function edit(Request $request): View
    {
        [$previousAt, $previousIp] = $this->previousLogin($request);

        return view('profile.own', [
            'user' => $request->user(),
            'layout' => $this->panel().'-layout',
            'prefix' => $this->panel(),
            'areaLabel' => $this->areaLabel($request),
            'previousLoginAt' => $previousAt,
            'previousLoginIp' => $previousIp,
        ]);
    }

    public function update(UpdateOwnProfileRequest $request): RedirectResponse
    {
        // Hanya field tervalidasi (panggilan, email, HP); nama/username/jabatan/area diabaikan.
        $request->user()->fill($request->validated())->save();

        return redirect()->route($this->profileRoute())->with('success', 'Profil berhasil diperbarui.');
    }
}
