<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\User;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TrialSeeder extends Seeder
{
    /**
     * Seeder data trial untuk testing dan demo.
     * Jalankan dengan: php artisan db:seed --class=TrialSeeder
     * 
     * PERINGATAN: Tolak berjalan di production.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('TrialSeeder tidak boleh dijalankan di environment production!');
            return;
        }

        $this->command->info('🌱 Mulai seeding data trial...');
        $this->command->newLine();

        // Area HARUS dibuat paling awal karena diperlukan oleh Users
        $this->seedMasterAreas();
        $this->seedMasterUsers();

        $this->command->newLine();
        $this->command->info('✅ Seeding data trial selesai!');
    }

    /**
     * Seed data trial untuk halaman List Area Master (/master/areas).
     * Membuat ±15 area Jawa Timur, 2-3 nonaktif, beberapa tanpa ASM.
     */
    private function seedMasterAreas(): void
    {
        $this->command->info('📍 Seeding data untuk halaman List Area Master...');

        // Data area Jawa Timur
        $areasData = [
            // Area aktif dengan deskripsi
            ['name' => 'Surabaya Pusat', 'description' => 'Wilayah Surabaya bagian pusat dan sekitarnya', 'is_active' => true],
            ['name' => 'Surabaya Timur', 'description' => 'Mencakup Rungkut, Tenggilis, Gubeng', 'is_active' => true],
            ['name' => 'Surabaya Barat', 'description' => 'Mencakup Benowo, Lakarsantri, Sambikerep', 'is_active' => true],
            ['name' => 'Sidoarjo', 'description' => 'Kabupaten Sidoarjo dan sekitarnya', 'is_active' => true],
            ['name' => 'Gresik', 'description' => 'Kabupaten Gresik termasuk Manyar dan Driyorejo', 'is_active' => true],
            ['name' => 'Mojokerto Kota', 'description' => 'Kota Mojokerto', 'is_active' => true],
            ['name' => 'Mojokerto Kabupaten', 'description' => 'Kabupaten Mojokerto', 'is_active' => true],
            ['name' => 'Jombang', 'description' => 'Kabupaten Jombang dan sekitarnya', 'is_active' => true],
            ['name' => 'Malang Kota', 'description' => 'Kota Malang', 'is_active' => true],
            ['name' => 'Malang Kabupaten', 'description' => 'Kabupaten Malang bagian utara', 'is_active' => true],
            ['name' => 'Pasuruan', 'description' => 'Kota dan Kabupaten Pasuruan', 'is_active' => true],
            ['name' => 'Lamongan', 'description' => 'Kabupaten Lamongan', 'is_active' => true],
            
            // Area nonaktif (tidak digunakan lagi)
            ['name' => 'Bojonegoro', 'description' => 'Kabupaten Bojonegoro (sudah tidak dipakai)', 'is_active' => false],
            ['name' => 'Tuban', 'description' => 'Kabupaten Tuban (digabung dengan Lamongan)', 'is_active' => false],
            
            // Area aktif tanpa deskripsi (untuk testing)
            ['name' => 'Bangkalan', 'description' => null, 'is_active' => true],
        ];

        $areas = [];
        foreach ($areasData as $data) {
            $areas[] = Area::updateOrCreate(
                ['name' => $data['name']],
                [
                    'description' => $data['description'],
                    'is_active' => $data['is_active'],
                ]
            );
        }

        // Cetak ringkasan
        $this->command->newLine();
        $this->command->table(
            ['Nama Area', 'Deskripsi', 'Status'],
            collect($areas)->map(fn ($a) => [
                $a->name,
                $a->description ? (strlen($a->description) > 40 ? substr($a->description, 0, 37) . '...' : $a->description) : '-',
                $a->is_active ? 'Aktif' : 'Nonaktif',
            ])->toArray()
        );

        $activeCount = collect($areas)->where('is_active', true)->count();
        $inactiveCount = collect($areas)->where('is_active', false)->count();

        $this->command->info("📈 Total: {$activeCount} area aktif, {$inactiveCount} nonaktif");
    }

    /**
     * Seed data trial untuk halaman List Pengguna Master (/master/users).
     * Membuat akun ASM dan Logistik dengan data yang bervariasi.
     */
    private function seedMasterUsers(): void
    {
        $this->command->info('📊 Seeding data untuk halaman List Pengguna Master...');

        // 1. Ambil area yang sudah dibuat sebelumnya
        $areas = Area::where('is_active', true)->take(3)->get();
        if ($areas->isEmpty()) {
            $this->command->warn('⚠️  Area tidak ditemukan, skip seeding users');
            return;
        }

        // 2. Seed tetap untuk data yang konsisten
        $faker = Faker::create('id_ID');
        $faker->seed(12345);

        // Password sama untuk semua: "password"
        $password = Hash::make('password');

        $users = [];

        // 3. Buat akun ASM (13 akun)
        $asmData = [
            // Aktif dengan data lengkap
            ['username' => 'asm.surabaya', 'name' => 'Budi Santoso', 'nickname' => 'Budi', 'email' => 'budi.santoso@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 730, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.malang', 'name' => 'Siti Nurhaliza', 'nickname' => 'Siti', 'email' => 'siti.nur@example.com', 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 450, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.sidoarjo', 'name' => 'Ahmad Fauzi', 'nickname' => 'Fauzi', 'email' => 'ahmad.fauzi@example.com', 'area_id' => $areas[2]->id, 'is_active' => true, 'joined_days_ago' => 365, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.gresik', 'name' => 'Dewi Lestari', 'nickname' => 'Dewi', 'email' => 'dewi.lestari@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 180, 'has_nik' => true, 'has_rekening' => true],
            
            // Aktif dengan email dan rekening kosong (cek tampilan "-")
            ['username' => 'asm.pasuruan', 'name' => 'Rudi Hartono', 'nickname' => null, 'email' => null, 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 90, 'has_nik' => true, 'has_rekening' => false],
            ['username' => 'asm.mojokerto', 'name' => 'Rina Kusuma', 'nickname' => 'Rina', 'email' => null, 'area_id' => $areas[2]->id, 'is_active' => true, 'joined_days_ago' => 60, 'has_nik' => true, 'has_rekening' => false],
            
            // Nama panjang untuk cek tampilan terpotong
            ['username' => 'asm.lamongan', 'name' => 'Muhammad Abdul Rahman Al-Hakim Wijaya Kusuma', 'nickname' => 'Rahman', 'email' => 'rahman.wijaya@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 45, 'has_nik' => true, 'has_rekening' => true],
            
            // Nonaktif
            ['username' => 'asm.jombang', 'name' => 'Eko Prasetyo', 'nickname' => 'Eko', 'email' => 'eko.prasetyo@example.com', 'area_id' => $areas[1]->id, 'is_active' => false, 'joined_days_ago' => 540, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.bojonegoro', 'name' => 'Lina Marlina', 'nickname' => null, 'email' => null, 'area_id' => $areas[2]->id, 'is_active' => false, 'joined_days_ago' => 420, 'has_nik' => true, 'has_rekening' => false],
            ['username' => 'asm.tuban', 'name' => 'Hendra Gunawan', 'nickname' => 'Hendra', 'email' => 'hendra.gunawan@example.com', 'area_id' => $areas[0]->id, 'is_active' => false, 'joined_days_ago' => 300, 'has_nik' => true, 'has_rekening' => true],
            
            // Tambahan untuk mencukupkan paginasi (lebih dari 15 total)
            ['username' => 'asm.bangkalan', 'name' => 'Fajar Ramadhan', 'nickname' => 'Fajar', 'email' => 'fajar.r@example.com', 'area_id' => $areas[2]->id, 'is_active' => true, 'joined_days_ago' => 150, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.sampang', 'name' => 'Dian Puspitasari', 'nickname' => 'Dian', 'email' => 'dian.puspa@example.com', 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 120, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.pamekasan', 'name' => 'Yudi Setiawan', 'nickname' => 'Yudi', 'email' => 'yudi.setiawan@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 100, 'has_nik' => true, 'has_rekening' => true],
        ];

        foreach ($asmData as $data) {
            $users[] = $this->createUser(User::ROLE_ASM, $data, $password, $faker);
        }

        // 4. Buat akun Logistik (4 akun)
        $logistikData = [
            // Aktif
            ['username' => 'logistik.gudang1', 'name' => 'Bambang Suryanto', 'nickname' => 'Bambang', 'email' => 'bambang.s@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 400, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'logistik.gudang2', 'name' => 'Wati Susilowati', 'nickname' => 'Wati', 'email' => 'wati.susi@example.com', 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 250, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'logistik.gudang4', 'name' => 'Slamet Riyadi', 'nickname' => 'Slamet', 'email' => 'slamet.riyadi@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 320, 'has_nik' => true, 'has_rekening' => true],
            
            // Nonaktif dengan email kosong
            ['username' => 'logistik.gudang3', 'name' => 'Agus Widodo', 'nickname' => null, 'email' => null, 'area_id' => $areas[2]->id, 'is_active' => false, 'joined_days_ago' => 180, 'has_nik' => true, 'has_rekening' => false],
        ];

        foreach ($logistikData as $data) {
            $users[] = $this->createUser(User::ROLE_LOGISTIK, $data, $password, $faker);
        }

        // 5. Cetak tabel ringkasan
        $this->printSummaryTable($users);
    }

    /**
     * Buat atau perbarui satu akun user.
     */
    private function createUser(string $role, array $data, string $password, $faker): User
    {
        $phone = $faker->numerify('08##########');
        $nik = $data['has_nik'] ? $faker->numerify('35##############') : null;
        $rekening = $data['has_rekening'] ? $faker->numerify('##########') : null;
        
        $joinedAt = now()->subDays($data['joined_days_ago']);
        
        $position = match($role) {
            User::ROLE_ASM => 'Area Sales Manager',
            User::ROLE_LOGISTIK => 'Staff Logistik',
            default => null,
        };

        $user = User::updateOrCreate(
            ['username' => $data['username']],
            [
                'name' => $data['name'],
                'password' => $password,
                'role' => $role,
                'phone' => $phone,
                'email' => $data['email'],
                'nickname' => $data['nickname'],
                'area_id' => $data['area_id'],
                'joined_at' => $joinedAt,
                'position' => $position,
                'nik' => $nik,
                'bni_account_number' => $rekening,
                'payment_provider' => $rekening ? 'bni' : null,
                'account_holder_name' => $rekening ? $data['name'] : null,
                'is_active' => $data['is_active'],
                'approval_status' => User::APPROVAL_APPROVED,
                'approved_by' => 1, // Master ID
                'approved_at' => $joinedAt,
                'created_by' => 1, // Master ID
            ]
        );

        return $user;
    }

    /**
     * Cetak tabel ringkasan ke terminal.
     */
    private function printSummaryTable(array $users): void
    {
        $this->command->newLine();
        $this->command->table(
            ['Username', 'Nama', 'Role', 'Area', 'Status'],
            collect($users)->map(fn ($u) => [
                $u->username,
                strlen($u->name) > 30 ? substr($u->name, 0, 27) . '...' : $u->name,
                $u->roleLabel(),
                $u->area?->name ?? '-',
                $u->is_active ? 'Aktif' : 'Nonaktif',
            ])->toArray()
        );

        $asmCount = collect($users)->where('role', User::ROLE_ASM)->count();
        $logistikCount = collect($users)->where('role', User::ROLE_LOGISTIK)->count();
        $activeCount = collect($users)->where('is_active', true)->count();

        $this->command->info("📈 Total: {$asmCount} ASM, {$logistikCount} Logistik ({$activeCount} aktif)");
    }
}
