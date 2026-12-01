<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Data testing bersama tim (master, ASM, 2 Sales, Logistik, 6 outlet, 13 produk, stok, task,
 * kunjungan, order, konsinyasi, pesan, approval). Tidak dipanggil DatabaseSeeder.
 *
 * MENGHAPUS ISI tabel yang ada di data ini, lalu mengisinya ulang (ID sama di semua laptop).
 * Jalankan di database lokal:
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Semua akun: password "password". Email/HP/NIK/rekening = dummy (NIK & rekening dienkripsi
 * dengan APP_KEY laptop masing-masing). Foto tidak ikut (path dikosongkan; foto kunjungan
 * tetap berisi path, gambarnya tidak ada). Sumber: database/seeders/data/demo_data.php.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoDataSeeder tidak boleh dijalankan di production.');

            return;
        }

        $data = require database_path('seeders/data/demo_data.php');
        $password = Hash::make('password');

        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($data, $password) {
                // SQLite mengabaikan "foreign_keys = OFF" di dalam transaksi (mis. test RefreshDatabase):
                // tunda pengecekan FK sampai commit, saat semua baris (termasuk relasi melingkar) sudah ada.
                if (DB::getDriverName() === 'sqlite') {
                    DB::statement('PRAGMA defer_foreign_keys = ON');
                }

                foreach ($data['tables'] as $table => $rows) {
                    DB::table($table)->delete();

                    // Hanya kolom yang ada di skema sekarang (migration baru tidak membuat seeder gagal).
                    $columns = array_flip(Schema::getColumnListing($table));
                    $rows = array_map(fn (array $row) => array_intersect_key($row, $columns), $rows);

                    if ($table === 'users') {
                        $rows = array_map(fn (array $row) => $this->user($row, $password, $data['sensitive']), $rows);
                    }

                    foreach (array_chunk($rows, 200) as $chunk) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        $this->resetAutoIncrement(array_keys($data['tables']));

        $this->command?->info('Data testing dimuat. Login: master / asm / sales / sales1 / logistik, password "password".');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array{id: int, nik: int, acc: int}>  $sensitive
     * @return array<string, mixed>
     */
    private function user(array $row, string $password, array $sensitive): array
    {
        $flags = collect($sensitive)->firstWhere('id', $row['id']) ?? ['nik' => 0, 'acc' => 0];
        $id = str_pad((string) $row['id'], 4, '0', STR_PAD_LEFT);
        $nik = '351600000000'.$id; // 16 digit dummy (kode wilayah Mojokerto)

        return array_merge($row, [
            'password' => $password,
            'nik' => $flags['nik'] ? Crypt::encryptString($nik) : null,
            'nik_hash' => $flags['nik'] ? User::hashNik($nik) : null,
            'bni_account_number' => $flags['acc'] ? Crypt::encryptString('1234560'.$id) : null,
        ]);
    }

    /** MySQL: lanjutkan AUTO_INCREMENT setelah ID terbesar, supaya data baru tidak bentrok. */
    private function resetAutoIncrement(array $tables): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ($tables as $table) {
            if (! Schema::hasColumn($table, 'id')) {
                continue;
            }
            $next = (int) DB::table($table)->max('id') + 1;
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = {$next}");
        }
    }
}
