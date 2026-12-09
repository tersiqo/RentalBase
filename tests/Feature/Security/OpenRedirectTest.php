<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\SafeRedirectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regression tests untuk celah open redirect pada parameter "redirect"
 * di alur autentikasi (login, registrasi customer, logout, OAuth Google).
 *
 * Validasi lama hanya memeriksa apakah string mengandung "/client/",
 * "localhost" atau "127.0.0.1", sehingga URL eksternal bisa lolos:
 *   https://evil.example/client/
 *   https://evil.example/?localhost
 *   //evil.example/client/
 */
class OpenRedirectTest extends TestCase
{
    use RefreshDatabase;

    private const DEFAULT_CUSTOMER_TARGET = '/#mitra-rental';

    /**
     * @return array<string, array{0: string}>
     */
    public static function maliciousRedirectProvider(): array
    {
        return [
            'eksternal dengan path /client/' => ['https://evil.example/client/'],
            'eksternal dengan petunjuk localhost' => ['https://evil.example/?localhost'],
            'eksternal dengan petunjuk 127.0.0.1' => ['https://evil.example/?127.0.0.1'],
            'protocol relative' => ['//evil.example/client/'],
            'userinfo menyamar sebagai host lokal' => ['https://localhost@evil.example/client/'],
            'skema javascript' => ['javascript:alert(document.cookie)'],
            'eksternal polos' => ['https://evil.example/phish'],
            'subdomain tiruan dari host lokal' => ['https://evil-localhost.example/client/'],
        ];
    }

    private function makeCustomer(): User
    {
        return User::factory()->create([
            'role' => 'customer',
            'email' => 'korban@example.com',
            'password' => bcrypt('password123'),
            'status' => 'aktif',
            'client_id' => null,
        ]);
    }

    #[DataProvider('maliciousRedirectProvider')]
    public function test_customer_login_menolak_redirect_eksternal(string $target): void
    {
        $this->makeCustomer();

        $response = $this->post('/login', [
            'email' => 'korban@example.com',
            'password' => 'password123',
            'login_type' => 'customer',
            'redirect' => $target,
        ]);

        $response->assertRedirect(self::DEFAULT_CUSTOMER_TARGET);
        $this->assertAuthenticated();
    }

    public function test_customer_login_masih_mengizinkan_redirect_internal_relatif(): void
    {
        $this->makeCustomer();

        $response = $this->post('/login', [
            'email' => 'korban@example.com',
            'password' => 'password123',
            'login_type' => 'customer',
            'redirect' => '/client/babyrental/cart',
        ]);

        $response->assertRedirect('/client/babyrental/cart');
    }

    public function test_customer_login_masih_mengizinkan_redirect_absolut_ke_host_aplikasi(): void
    {
        $this->makeCustomer();

        $response = $this->post('/login', [
            'email' => 'korban@example.com',
            'password' => 'password123',
            'login_type' => 'customer',
            'redirect' => 'http://localhost/client/babyrental/cart',
        ]);

        $response->assertRedirect('http://localhost/client/babyrental/cart');
    }

    public function test_registrasi_customer_menolak_redirect_eksternal(): void
    {
        $response = $this->post('/register', [
            'name' => 'Budi Pelanggan',
            'email' => 'budi.baru@example.com',
            'phone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'redirect' => 'https://evil.example/client/',
        ]);

        $response->assertRedirect(self::DEFAULT_CUSTOMER_TARGET);
        $this->assertAuthenticated();
    }

    public function test_registrasi_customer_masih_mengizinkan_redirect_internal(): void
    {
        $response = $this->post('/register', [
            'name' => 'Budi Pelanggan',
            'email' => 'budi.baru@example.com',
            'phone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'redirect' => '/client/babyrental',
        ]);

        $response->assertRedirect('/client/babyrental');
    }

    public function test_logout_menolak_redirect_eksternal(): void
    {
        $customer = $this->makeCustomer();

        $response = $this->actingAs($customer)->post('/logout', [
            'redirect' => 'https://evil.example/logout-phish',
        ]);

        $response->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_logout_masih_mengizinkan_redirect_internal(): void
    {
        $customer = $this->makeCustomer();

        $response = $this->actingAs($customer)->post('/logout', [
            'redirect' => '/register-tenant',
        ]);

        $response->assertRedirect('/register-tenant');
    }

    public function test_service_hanya_meloloskan_url_internal(): void
    {
        // Aman: path relatif
        $this->assertSame('/client/babyrental', SafeRedirectService::url('/client/babyrental', '/fallback'));
        $this->assertSame('/#mitra-rental', SafeRedirectService::url('/#mitra-rental', '/fallback'));

        // Aman: host aplikasi (localhost dihitung host aplikasi pada env testing)
        $this->assertSame('http://localhost/client/babyrental', SafeRedirectService::url('http://localhost/client/babyrental', '/fallback'));

        // Tidak aman: semuanya jatuh ke fallback
        foreach (array_column(self::maliciousRedirectProvider(), 0) as $target) {
            $this->assertSame('/fallback', SafeRedirectService::url($target, '/fallback'), "Payload lolos: {$target}");
        }
    }

    public function test_service_menolak_url_kosong_dan_karakter_kontrol(): void
    {
        $this->assertSame('/fallback', SafeRedirectService::url(null, '/fallback'));
        $this->assertSame('/fallback', SafeRedirectService::url('', '/fallback'));
        $this->assertSame('/fallback', SafeRedirectService::url("https://evil.example/client/\r\nSet-Cookie: a=b", '/fallback'));
        $this->assertSame('/fallback', SafeRedirectService::url('https://evil.example\\@localhost/client/', '/fallback'));
    }
}
