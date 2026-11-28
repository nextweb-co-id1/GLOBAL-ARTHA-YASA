<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('consignment_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_amount')->nullable()->after('total')->comment('Nominal pembayaran (hanya untuk type=lapor)');
            $table->date('paid_at')->nullable()->after('payment_amount')->comment('Tanggal pembayaran');
            $table->string('payment_proof_path')->nullable()->after('paid_at')->comment('Path bukti pembayaran');
            $table->text('payment_notes')->nullable()->after('payment_proof_path')->comment('Catatan pembayaran');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('consignment_documents', function (Blueprint $table) {
            $table->dropColumn(['payment_amount', 'paid_at', 'payment_proof_path', 'payment_notes']);
        });
    }
};
