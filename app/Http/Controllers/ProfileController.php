<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View|RedirectResponse
    {
        // Master & ASM punya halaman profil sendiri.
        if ($request->user()->isMaster()) {
            return Redirect::route('master.profile.edit');
        }
        if ($request->user()->isAsm()) {
            return Redirect::route('asm.profile.edit');
        }
        // Sales & Logistik punya halaman profil di panelnya.
        if ($request->user()->isSales()) {
            return Redirect::route('sales.profile.edit');
        }
        if ($request->user()->isLogistik()) {
            return Redirect::route('logistik.profile.edit');
        }

        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        // ASM mengubah profil lewat /asm/profile (nama lengkap diatur Master).
        abort_if($request->user()->isAsm(), 403, 'Ubah profil ASM lewat halaman Profil Saya.');
        abort_if($request->user()->isSales() || $request->user()->isLogistik(), 403, 'Ubah profil lewat halaman Profil Saya di panel Anda.');

        // Hanya field yang tervalidasi (nama) yang disimpan; username tidak bisa diubah di sini.
        $request->user()->fill($request->validated());

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Akun master & ASM tidak bisa menghapus dirinya sendiri.
        abort_if($request->user()->isMaster(), 403, 'Akun master tidak bisa dihapus.');
        abort_if($request->user()->isAsm(), 403, 'Akun ASM tidak bisa dihapus.');
        // Akun Sales & Logistik dikelola atasan (ASM/Master), tidak bisa menghapus dirinya sendiri.
        abort_if($request->user()->isSales() || $request->user()->isLogistik(), 403, 'Akun ini dikelola atasan dan tidak bisa dihapus sendiri.');

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
