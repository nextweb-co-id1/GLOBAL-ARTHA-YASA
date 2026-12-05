<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rotasi area ASM boleh dihapus (termasuk yang sudah selesai). Hapus = soft delete supaya
 * riwayat tetap ada di database; rotasi terhapus tidak tampil dan tidak dipakai AsmScope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asm_area_rotations', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['asm_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::table('asm_area_rotations', function (Blueprint $table) {
            $table->dropIndex(['asm_id', 'deleted_at']);
            $table->dropSoftDeletes();
        });
    }
};
