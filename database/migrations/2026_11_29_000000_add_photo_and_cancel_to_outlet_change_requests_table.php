<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengajuan perubahan outlet:
     * - photo_path   : foto baru yang diajukan (disk privat "local"), dipindah ke foto outlet saat disetujui.
     * - cancelled_at : waktu pengaju membatalkan pengajuan yang masih menunggu.
     * - status       : enum -> string agar menerima "cancelled" (RequestStatus::Cancelled).
     */
    public function up(): void
    {
        Schema::table('outlet_change_requests', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
            $table->string('photo_path')->nullable()->after('changes');
            $table->timestamp('cancelled_at')->nullable()->after('applied_at');
        });
    }

    public function down(): void
    {
        Schema::table('outlet_change_requests', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'cancelled_at']);
        });
        Schema::table('outlet_change_requests', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->change();
        });
    }
};
