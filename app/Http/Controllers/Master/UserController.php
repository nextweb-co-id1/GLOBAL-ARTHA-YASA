<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ResetUserPasswordRequest;
use App\Http\Requests\Master\StoreUserRequest;
use App\Http\Requests\Master\UpdateUserRequest;
use App\Models\Area;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Halaman Pengguna (role master): kelola akun ASM dan Logistik (tambah, lihat, ubah,
 * aktif/nonaktif, hapus/soft delete, reset password).
 *
 * Akun master dan akun Sales tidak pernah tampil/diubah di sini (lihat Route::bind
 * 'managedUser' -> 404). Akun Sales dibuat ASM dan disetujui Master di halaman Approval.
 */
class UserController extends Controller
{
    public const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);

        $users = User::query()
            ->whereIn('role', User::MANAGEABLE_ROLES)
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('nickname', 'like', $term));
            })
            ->when($filters['role'] !== '', fn (Builder $q) => $q->where('role', $filters['role']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('is_active', $filters['status'] === 'aktif'))
            ->when($filters['area'] !== '', fn (Builder $q) => $q->where('area_id', $filters['area']))
            ->with('area:id,name')
            // Jumlah sales bawahan ASM (sales yang sudah dihapus tidak dihitung).
            ->withCount([
                'sales',
                'sales as active_sales_count' => fn (Builder $q) => $q->where('is_active', true),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Kartu statistik: hanya akun yang sudah disetujui (akun terhapus tersaring SoftDeletes).
        $stats = User::query()
            ->whereIn('role', User::MANAGEABLE_ROLES)
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->toBase()
            ->selectRaw('SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) AS asm', [User::ROLE_ASM])
            ->selectRaw('SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) AS logistik', [User::ROLE_LOGISTIK])
            ->selectRaw('SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) AS active', [true])
            ->first();

        return view('master.users.index', [
            'stats'       => [
                'asm'      => (int) ($stats->asm ?? 0),
                'logistik' => (int) ($stats->logistik ?? 0),
                'active'   => (int) ($stats->active ?? 0),
            ],
            'users'       => $users,
            'filters'     => $filters,
            'totalUsers'  => User::query()->whereIn('role', User::MANAGEABLE_ROLES)->count(),
            'areaOptions' => Area::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('master.users.create', [
            'user'        => new User(['role' => null, 'is_active' => true]),
            'areaOptions' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $this->withDefaultPosition($request->validated(), $request->validated('role'));

        // Akun buatan Master langsung disetujui.
        $masterId = $request->user()->id;
        $data += [
            'approval_status' => User::APPROVAL_APPROVED,
            'approved_by'     => $masterId,
            'approved_at'     => now(),
            'created_by'      => $masterId,
        ];

        $user = User::create($data);

        return redirect()
            ->route('master.users.index')
            ->with('success', "Pengguna {$user->username} berhasil ditambahkan.");
    }

    public function show(User $managedUser): View
    {
        $managedUser->loadMissing([
            'area:id,name,is_active',
            'creator:id,name,username,role',
            'approver:id,name,username',
            // Sales bawahan ASM: ringkas & read-only (halaman Sales terpisah).
            'sales' => fn ($q) => $q->select(['id', 'name', 'username', 'asm_id', 'area_id', 'is_active'])->orderBy('name'),
            'sales.area:id,name',
            // Area dari rotasi yang berjalan hari ini (khusus ASM).
            'activeAreas' => fn ($q) => $q->select(['areas.id', 'areas.name'])->orderBy('areas.name'),
        ])->loadCount([
            'sales as active_sales_count' => fn (Builder $q) => $q->where('is_active', true),
        ]);

        return view('master.users.show', [
            'user'      => $managedUser,
            // Nilai NIK/rekening lengkap hanya dikirim ke halaman untuk role master.
            'canReveal' => (bool) request()->user()?->isMaster(),
        ]);
    }

    public function edit(User $managedUser): View
    {
        $managedUser->loadMissing('area:id,name,is_active');

        return view('master.users.edit', [
            'user'        => $managedUser,
            'areaOptions' => Area::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(UpdateUserRequest $request, User $managedUser): RedirectResponse
    {
        // Role tidak ada di data tervalidasi: role dikunci di form ubah.
        $data = $this->withDefaultPosition($request->validated(), $managedUser->role);

        // NIK & rekening dikosongkan di form = tidak diubah.
        foreach (['nik', 'bni_account_number'] as $secret) {
            if (blank($data[$secret] ?? null)) {
                unset($data[$secret]);
            }
        }

        $managedUser->update($data);

        return redirect()
            ->route('master.users.index')
            ->with('success', "Pengguna {$managedUser->username} berhasil diperbarui.");
    }

    public function toggleStatus(User $managedUser): RedirectResponse
    {
        $managedUser->is_active = ! $managedUser->is_active;
        $managedUser->save();

        if (! $managedUser->is_active) {
            $this->endSessions($managedUser);
        }

        $action = $managedUser->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Pengguna {$managedUser->username} berhasil {$action}.");
    }

    public function resetPassword(ResetUserPasswordRequest $request, User $managedUser): RedirectResponse
    {
        $managedUser->password = $request->validated('password'); // di-hash oleh cast 'hashed'
        $managedUser->save();

        // Password lama tidak boleh tetap dipakai lewat sesi / "ingat saya" yang masih aktif.
        $this->endSessions($managedUser);

        return redirect()
            ->route('master.users.edit', $managedUser)
            ->with('success', "Password pengguna {$managedUser->username} berhasil direset.");
    }

    /**
     * Reset password ke default "password" (dari modal konfirmasi di halaman detail).
     */
    public function resetPasswordDefault(Request $request, User $managedUser): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8'],
        ]);

        $managedUser->password = $validated['password']; // di-hash oleh cast 'hashed'
        $managedUser->save();

        // Password lama tidak boleh tetap dipakai lewat sesi / "ingat saya" yang masih aktif.
        $this->endSessions($managedUser);

        return redirect()
            ->route('master.users.show', $managedUser)
            ->with('success', "Password pengguna {$managedUser->username} berhasil direset.");
    }

    /**
     * Hapus akun (soft delete). Akun tidak tampil lagi dan tidak bisa login,
     * tapi riwayat datanya tetap tersimpan.
     */
    public function destroy(Request $request, User $managedUser): RedirectResponse
    {
        if ($managedUser->isAsm()) {
            // Relasi sales() otomatis mengabaikan sales yang sudah dihapus.
            $salesCount = $managedUser->sales()->count();

            if ($salesCount > 0) {
                return back()->with('error', "ASM ini masih membawahi {$salesCount} sales. Pindahkan sales-nya dulu.");
            }
        }

        $this->endSessions($managedUser);
        $managedUser->delete();

        $message = "Pengguna {$managedUser->username} berhasil dihapus.";

        // Dari halaman daftar: kembali ke daftar dengan filter yang sama.
        // Dari halaman lain (mis. detail akun yang baru dihapus): ke daftar.
        $previous = url()->previous();
        $indexUrl = route('master.users.index');
        if (parse_url($previous, PHP_URL_PATH) === parse_url($indexUrl, PHP_URL_PATH)) {
            return redirect()->to($previous)->with('success', $message);
        }

        return redirect()->route('master.users.index')->with('success', $message);
    }

    /**
     * Jabatan kosong diisi otomatis sesuai role.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaultPosition(array $data, ?string $role): array
    {
        if (blank($data['position'] ?? null)) {
            $data['position'] = User::DEFAULT_POSITIONS[$role] ?? null;
        }

        return $data;
    }

    /**
     * Nilai filter dari query string (nilai tidak dikenal diabaikan).
     *
     * @return array{q: string, role: string, status: string, area: string}
     */
    private function filters(Request $request): array
    {
        $role   = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');
        $area   = (string) $request->query('area', '');

        return [
            'q'      => trim(mb_substr((string) $request->query('q', ''), 0, 100)),
            'role'   => in_array($role, User::MANAGEABLE_ROLES, true) ? $role : '',
            'status' => in_array($status, ['aktif', 'nonaktif'], true) ? $status : '',
            'area'   => ctype_digit($area) ? $area : '',
        ];
    }

    /**
     * Akhiri semua sesi login & token "ingat saya" milik akun ini.
     */
    private function endSessions(User $user): void
    {
        $user->setRememberToken(null);
        $user->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
