<?php

namespace App\Http\Controllers\Logistik;

use App\Http\Controllers\Concerns\EditsOwnProfile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Profil Saya (Logistik): nama panggilan, email, no HP, password. Logistik mengelola semua area. */
class ProfileController extends Controller
{
    use EditsOwnProfile;

    protected function panel(): string
    {
        return 'logistik';
    }

    protected function areaLabel(Request $request): string
    {
        return 'Semua area';
    }
}
