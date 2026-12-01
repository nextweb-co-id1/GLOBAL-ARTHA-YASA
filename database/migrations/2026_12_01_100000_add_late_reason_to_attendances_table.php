<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            // Alasan terlambat (wajib bagi Sales bila absen datang lewat jam masuk + toleransi).
            $table->text('late_reason')->nullable()->after('late_minutes');
            // Bukti terlambat (opsional; foto/PDF) di disk private, dibuka lewat private.files.show.
            $table->string('late_proof_path')->nullable()->after('late_reason');
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['late_reason', 'late_proof_path']);
        });
    }
};
