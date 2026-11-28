<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Concerns\EditsOwnProfile;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/** Profil Saya (Sales): nama panggilan, email, no HP, password. Area = area kerja hari ini. */
class ProfileController extends Controller
{
    use EditsOwnProfile;

    protected function panel(): string
    {
        return 'sales';
    }

    protected function areaLabel(Request $request): string
    {
        return (string) $request->user()->currentArea()?->name;
    }
}
