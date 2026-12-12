<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit verifikasi bukti pembayaran denda keterlambatan.
 *
 * Sebelumnya bukti bayar denda otomatis dianggap lunas saat admin memproses
 * pengembalian, tanpa ada keputusan terima/tolak. Kolom ini menyimpan siapa
 * yang memverifikasi, kapan, dan alasan bila bukti ditolak.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->foreignId('late_fee_verified_by')->nullable()->after('late_fee_proof')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('late_fee_verified_at')->nullable()->after('late_fee_verified_by');
            $table->text('late_fee_rejection_reason')->nullable()->after('late_fee_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('late_fee_verified_by');
            $table->dropColumn(['late_fee_verified_at', 'late_fee_rejection_reason']);
        });
    }
};
