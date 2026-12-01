<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rekening pembayaran: semua bank & e-wallet (config/payment_providers.php), bukan hanya BNI.
        // Nomor tetap di kolom bni_account_number (terenkripsi; nama kolom historis).
        Schema::table('users', function (Blueprint $table) {
            $table->string('payment_provider', 40)->nullable()->after('bni_account_number');
            $table->string('payment_provider_other', 100)->nullable()->after('payment_provider'); // bila "lainnya"
            $table->string('account_holder_name', 100)->nullable()->after('payment_provider_other');
        });

        // Data lama: semua nomor yang sudah ada adalah rekening BNI.
        DB::table('users')->whereNotNull('bni_account_number')->update(['payment_provider' => 'bni']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['payment_provider', 'payment_provider_other', 'account_holder_name']);
        });
    }
};
