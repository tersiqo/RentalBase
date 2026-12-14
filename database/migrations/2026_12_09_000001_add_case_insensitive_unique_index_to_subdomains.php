<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guard di level database: subdomain unik tanpa memandang huruf besar/kecil.
 *
 * Sebelumnya validasi aplikasi memakai aturan case-sensitive, sementara nilai
 * yang disimpan selalu lowercase. Akibatnya input seperti "BabyRental" lolos
 * validasi lalu gagal saat insert (SQLSTATE 23505). Index fungsional ini
 * memastikan database sendiri yang menolak variasi huruf besar/kecil, sehingga
 * celah serupa tidak bisa muncul lagi lewat jalur kode baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS clients_subdomain_lower_unique ON clients (lower(subdomain))'
        );

        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS client_registrations_subdomain_lower_unique ON client_registrations (lower(subdomain))'
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS client_registrations_subdomain_lower_unique');
        DB::statement('DROP INDEX IF EXISTS clients_subdomain_lower_unique');
    }
};
