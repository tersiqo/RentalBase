<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dukungan pencatatan pembayaran denda keterlambatan di tabel payments.
 *
 * Denda tunai tidak punya metode transfer maupun file bukti, sehingga kedua
 * kolom tersebut harus nullable. Kolom payment_type membedakan pembayaran sewa,
 * denda, dan kompensasi agar relasi "latestPayment" tetap menunjuk pembayaran sewa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('client_payment_method_id')->nullable()->change();
            $table->string('payment_proof')->nullable()->change();
            $table->string('payment_type')->default('rental')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('payment_type');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('client_payment_method_id')->nullable(false)->change();
            $table->string('payment_proof')->nullable(false)->change();
        });
    }
};
