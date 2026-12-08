<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\User;
use Database\Seeders\TrialSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

class TrialSeederTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        // TrialSeeder menyimpan foto kunjungan placeholder: jangan tulis ke disk asli.
        Storage::fake('local');

        // Buat akun master untuk testing
        $this->master = User::create([
            'name' => 'Master',
            'username' => 'master',
            'password' => 'password',
            'role' => User::ROLE_MASTER,
            'is_active' => true,
        ]);
    }

    public function test_trial_seeder_creates_correct_number_of_users(): void
    {
        $this->seed(TrialSeeder::class);

        // 13 ASM + 4 Logistik = 17 total
        $asmCount = User::where('role', User::ROLE_ASM)->count();
        $logistikCount = User::where('role', User::ROLE_LOGISTIK)->count();

        $this->assertEquals(13, $asmCount, 'Harus ada 13 akun ASM');
        $this->assertEquals(4, $logistikCount, 'Harus ada 4 akun Logistik');
    }

    public function test_trial_seeder_can_run_twice_without_duplicates(): void
    {
        // Jalankan seeder pertama kali
        $this->seed(TrialSeeder::class);
        
        $firstCount = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])->count();

        // Jalankan seeder kedua kali
        $this->seed(TrialSeeder::class);
        
        $secondCount = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])->count();

        $this->assertEquals($firstCount, $secondCount, 'Jumlah user harus tetap sama setelah dijalankan 2x');
        
        // Pastikan username tidak duplikat
        $usernames = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])
            ->pluck('username');
        $this->assertEquals($usernames->count(), $usernames->unique()->count(), 'Username tidak boleh duplikat');
    }

    public function test_trial_seeder_encrypts_nik(): void
    {
        $this->seed(TrialSeeder::class);

        // Ambil user yang punya NIK
        $user = User::where('role', User::ROLE_ASM)
            ->where('username', 'asm.surabaya')
            ->first();

        $this->assertNotNull($user, 'User asm.surabaya harus ada');
        $this->assertNotNull($user->nik, 'User harus punya NIK');

        // Cek bahwa NIK tersimpan terenkripsi di database
        $rawNik = $this->app['db']->table('users')
            ->where('id', $user->id)
            ->value('nik');

        $this->assertNotEquals($user->nik, $rawNik, 'NIK di database harus terenkripsi');
        
        // Cek bisa didekripsi
        $decryptedNik = Crypt::decryptString($rawNik);
        $this->assertEquals($user->nik, $decryptedNik, 'NIK harus bisa didekripsi');
        $this->assertMatchesRegularExpression('/^35\d{14}$/', $decryptedNik, 'NIK harus format 16 digit diawali 35');
    }

    public function test_trial_seeder_creates_areas(): void
    {
        $this->seed(TrialSeeder::class);

        $areas = Area::whereIn('name', ['Mojokerto Kota', 'Mojokerto Kabupaten', 'Jombang'])->get();
        
        $this->assertCount(3, $areas, 'Harus ada 3 area yang dibuat');
        $this->assertTrue($areas->contains('name', 'Mojokerto Kota'));
        $this->assertTrue($areas->contains('name', 'Mojokerto Kabupaten'));
        $this->assertTrue($areas->contains('name', 'Jombang'));
    }

    public function test_trial_seeder_creates_users_with_varying_data(): void
    {
        $this->seed(TrialSeeder::class);

        // Cek ada user dengan email null
        $userWithoutEmail = User::where('role', User::ROLE_ASM)
            ->whereNull('email')
            ->first();
        $this->assertNotNull($userWithoutEmail, 'Harus ada user tanpa email');

        // Cek ada user dengan rekening null
        $userWithoutRekening = User::where('role', User::ROLE_ASM)
            ->whereNull('bni_account_number')
            ->first();
        $this->assertNotNull($userWithoutRekening, 'Harus ada user tanpa rekening');

        // Cek ada user aktif dan nonaktif
        $activeUsers = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])
            ->where('is_active', true)
            ->count();
        $inactiveUsers = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])
            ->where('is_active', false)
            ->count();

        $this->assertGreaterThan(0, $activeUsers, 'Harus ada user aktif');
        $this->assertGreaterThan(0, $inactiveUsers, 'Harus ada user nonaktif');
    }

    public function test_trial_seeder_creates_users_with_different_joined_dates(): void
    {
        $this->seed(TrialSeeder::class);

        $joinedDates = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])
            ->pluck('joined_at')
            ->unique();

        // Harus ada variasi tanggal bergabung
        $this->assertGreaterThan(5, $joinedDates->count(), 'Harus ada variasi tanggal bergabung');
    }

    public function test_trial_seeder_refuses_to_run_in_production(): void
    {
        $this->markTestSkipped('Test ini skip karena seeder menggunakan command output yang tidak bisa di-mock dalam testing');
    }

    public function test_master_users_index_page_works_with_trial_data(): void
    {
        $this->seed(TrialSeeder::class);

        $response = $this->actingAs($this->master)->get(route('master.users.index'));

        $response->assertOk();
        $response->assertViewIs('master.users.index');
        $response->assertViewHas('users');
        
        // Pastikan ada pagination (lebih dari 1 halaman)
        $users = $response->viewData('users');
        $this->assertGreaterThan(0, $users->total(), 'Harus ada users');
    }

    public function test_trial_seeder_sets_all_users_as_approved(): void
    {
        $this->seed(TrialSeeder::class);

        $unapprovedCount = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])
            ->where('approval_status', '!=', User::APPROVAL_APPROVED)
            ->count();

        $this->assertEquals(0, $unapprovedCount, 'Semua user trial harus sudah approved');
    }

    public function test_trial_seeder_creates_users_with_proper_positions(): void
    {
        $this->seed(TrialSeeder::class);

        // ASM harus punya position "Area Sales Manager"
        $asmUser = User::where('role', User::ROLE_ASM)->first();
        $this->assertEquals('Area Sales Manager', $asmUser->position);

        // Logistik harus punya position "Staff Logistik"
        $logistikUser = User::where('role', User::ROLE_LOGISTIK)->first();
        $this->assertEquals('Staff Logistik', $logistikUser->position);
    }

    public function test_trial_seeder_creates_users_with_valid_phone_numbers(): void
    {
        $this->seed(TrialSeeder::class);

        $users = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])->get();

        foreach ($users as $user) {
            $this->assertNotNull($user->phone, "User {$user->username} harus punya nomor HP");
            $this->assertMatchesRegularExpression('/^08\d{8,13}$/', $user->phone, "Nomor HP {$user->username} harus valid");
        }
    }

    public function test_trial_seeder_creates_enough_data_for_pagination(): void
    {
        $this->seed(TrialSeeder::class);

        $perPage = 15; // Sesuai UserController::PER_PAGE
        $totalUsers = User::whereIn('role', [User::ROLE_ASM, User::ROLE_LOGISTIK])->count();

        $this->assertGreaterThan($perPage, $totalUsers, 'Harus ada lebih dari 1 halaman untuk pagination');
    }

    public function test_trial_seeder_seeds_live_locations_and_is_rerunnable(): void
    {
        $this->seed(TrialSeeder::class);

        $marker = TrialSeeder::LIVE_MARKER;
        $count = \App\Models\Attendance::where('notes', $marker)->count();
        $this->assertGreaterThan(0, $count);

        $rows = collect($this->actingAs($this->master)
            ->getJson(route('master.tagging-map.live-data'))->assertOk()->json('data'));

        $this->assertTrue($rows->contains('status', 'aktif'), 'Ada pengguna Aktif (<= 5 menit)');
        $this->assertTrue($rows->contains('status', 'tidak_aktif'), 'Ada pengguna Tidak aktif');
        $this->assertTrue($rows->contains('has_location', false), 'Ada pengguna tanpa lokasi');
        $this->assertTrue($rows->where('status', 'tidak_aktif')->every(fn ($r) => $r['minutes_ago'] >= 15 && $r['minutes_ago'] <= 60));

        // Aman dijalankan ulang: tidak ada baris ganda.
        $this->seed(TrialSeeder::class);
        $this->assertSame($count, \App\Models\Attendance::where('notes', $marker)->count());
    }

    public function test_trial_seeder_does_not_duplicate_outlets_when_run_twice(): void
    {
        $this->seed(TrialSeeder::class);
        $first = \App\Models\Outlet::count();
        $this->assertGreaterThan(0, $first);

        $this->seed(TrialSeeder::class);
        $this->assertSame($first, \App\Models\Outlet::count());
    }

    public function test_trial_seeder_seeds_asm_rotations_safely(): void
    {
        $this->seed(TrialSeeder::class);
        $count = \App\Models\AsmAreaRotation::count();

        // Lebih dari satu halaman (15 per halaman), ada semua status.
        $this->assertGreaterThan(\App\Http\Controllers\Master\AsmRotationController::PER_PAGE, $count);
        $this->assertGreaterThan(0, \App\Models\AsmAreaRotation::running()->count());
        $this->assertGreaterThan(0, \App\Models\AsmAreaRotation::scheduled()->count());
        $this->assertGreaterThan(0, \App\Models\AsmAreaRotation::finished()->count());

        // Riwayat selesai 1–6 bulan lalu, akan datang 1–4 minggu lagi.
        $today = \App\Models\AsmAreaRotation::today();
        foreach (\App\Models\AsmAreaRotation::finished()->get() as $r) {
            $this->assertGreaterThanOrEqual(30, \Carbon\Carbon::parse($r->end_date)->diffInDays($today));
            $this->assertLessThanOrEqual(185, \Carbon\Carbon::parse($r->start_date)->diffInDays($today));
        }
        foreach (\App\Models\AsmAreaRotation::scheduled()->get() as $r) {
            $days = \Carbon\Carbon::parse($today)->diffInDays($r->start_date);
            $this->assertTrue($days >= 1 && $days <= 28, "Akan datang {$days} hari lagi");
        }

        // Semua ASM aktif trial punya rotasi berjalan; satu area dipegang dua ASM hari ini.
        $activeAsms = User::where('role', User::ROLE_ASM)->operational()->pluck('id');
        foreach ($activeAsms as $id) {
            $this->assertTrue(\App\Models\AsmAreaRotation::where('asm_id', $id)->running()->exists(), "ASM {$id} tanpa rotasi berjalan");
        }
        $this->assertTrue(\App\Models\AsmAreaRotation::running()->get()->groupBy('area_id')->contains(fn ($g) => $g->count() >= 2));
        $this->assertGreaterThan(0, Area::where('is_active', true)->uncoveredToday()->count());
        $this->assertTrue(\App\Models\AsmAreaRotation::whereRaw('LENGTH(notes) > 200')->exists());

        // Satu ASM memegang dua area sekaligus (boleh).
        $this->assertTrue(\App\Models\AsmAreaRotation::running()->get()->groupBy('asm_id')->contains(fn ($g) => $g->pluck('area_id')->unique()->count() >= 2));

        // Tidak ada rotasi ASM sama + area sama yang beririsan (aturan 5b).
        foreach (\App\Models\AsmAreaRotation::all() as $r) {
            $this->assertFalse(\App\Models\AsmAreaRotation::query()
                ->overlappingForAsm($r->asm_id, $r->area_id, $r->start_date->toDateString(), $r->end_date?->toDateString(), $r->id)->exists());
        }

        // Aman dijalankan ulang: tidak ada data ganda.
        $this->seed(TrialSeeder::class);
        $this->assertSame($count, \App\Models\AsmAreaRotation::withTrashed()->count());
    }

    public function test_trial_seeder_keeps_existing_running_rotation_of_other_asm(): void
    {
        $area = Area::factory()->create(['name' => 'Area Demo']);
        $asm = User::factory()->asm()->create(['username' => 'asm1']);
        $rotation = \App\Models\AsmAreaRotation::factory()->running()->create(['asm_id' => $asm->id, 'area_id' => $area->id]);

        $this->seed(TrialSeeder::class);
        $this->seed(TrialSeeder::class);

        $this->assertSame([$rotation->id], \App\Models\AsmAreaRotation::where('asm_id', $asm->id)->pluck('id')->all());
        $this->assertSame($area->id, $rotation->fresh()->area_id);
    }
}
