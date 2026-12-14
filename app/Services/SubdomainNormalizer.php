<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Menyeragamkan input subdomain sebelum divalidasi.
 *
 * Validasi bawaan Laravel (not_in, unique) dan unique index PostgreSQL bersifat
 * case-sensitive, sedangkan subdomain selalu disimpan dalam huruf kecil. Tanpa
 * normalisasi, input seperti "Admin" atau "BabyRental" lolos validasi lalu
 * bertabrakan saat insert (SQLSTATE 23505) atau memakai kata cadangan sistem.
 */
class SubdomainNormalizer
{
    public static function normalize(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return Str::lower(trim($value));
    }

    /**
     * Tulis ulang nilai subdomain di request menjadi huruf kecil sebelum
     * aturan validasi dijalankan.
     */
    public static function normalizeRequest(Request $request): void
    {
        if (! $request->has('subdomain')) {
            return;
        }

        $request->merge([
            'subdomain' => self::normalize($request->input('subdomain')),
        ]);
    }
}
