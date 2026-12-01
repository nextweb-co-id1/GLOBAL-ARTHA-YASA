<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MySQL/MariaDB dengan explicit_defaults_for_timestamp=0 (default MariaDB 10.4 / XAMPP) memberi
 * kolom TIMESTAMP NOT NULL pertama di tabel sifat "DEFAULT CURRENT_TIMESTAMP ON UPDATE
 * CURRENT_TIMESTAMP". Untuk visits.check_in_at artinya jam check-in TERTIMPA setiap kali baris
 * kunjungan diperbarui (mis. saat kunjungan diselesaikan), dan terisi jam server (WIB) bukan UTC.
 *
 * Perbaikan: definisikan ulang kolom tanpa ON UPDATE. SQLite (test) tidak terpengaruh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement('ALTER TABLE visits MODIFY check_in_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP');
    }

    public function down(): void
    {
        // Tidak dikembalikan: ON UPDATE CURRENT_TIMESTAMP adalah bug, bukan perilaku yang diinginkan.
    }
};
