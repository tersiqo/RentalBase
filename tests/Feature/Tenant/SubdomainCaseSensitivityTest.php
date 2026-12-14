<?php

namespace Tests\Feature\Tenant;

use App\Models\Client;
use App\Models\User;
use App\Services\SubdomainNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regresi bug "Input subdomain huruf kapital lolos dari kata terlarang".
 *
 * Validasi lama case-sensitive (not_in & unique), sedangkan nilai yang disimpan
 * selalu lowercase. Akibatnya "Admin" lolos cek kata cadangan lalu tersimpan
 * sebagai "admin", dan "BabyRental" lolos cek duplikat lalu gagal saat insert
 * (SQLSTATE 23505).
 */
class SubdomainCaseSensitivityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function reservedSubdomainProvider(): array
    {
        return [
            'admin lowercase' => ['admin'],
            'admin kapital di awal' => ['Admin'],
            'admin kapital semua' => ['ADMIN'],
            'admin campur' => ['aDmIn'],
            'owner kapital' => ['Owner'],
            'www kapital' => ['WWW'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function duplicateSubdomainProvider(): array
    {
        return [
            'lowercase sama persis' => ['babyrental'],
            'kapital di tengah' => ['BabyRental'],
            'kapital semua' => ['BABYRENTAL'],
        ];
    }

    private function existingTenant(): Client
    {
        return Client::create([
            'business_name' => 'Baby Rental Studio',
            'description' => 'Sewa perlengkapan bayi.',
            'subdomain' => 'babyrental',
            'status' => 'aktif',
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function stepOnePayload(string $subdomain, string $username = 'tokobaru'): array
    {
        return [
            'username' => $username,
            'email' => $username.'@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'business_name' => 'Toko '.$username,
            'subdomain' => $subdomain,
            'description' => 'Toko sewa alat pesta.',
            'owner_name' => 'Pemilik Toko',
            'phone' => '081234567890',
            'address' => 'Jl. Contoh No. 1 Malang',
            'plan_name' => 'starter',
            'terms' => '1',
        ];
    }

    #[DataProvider('reservedSubdomainProvider')]
    public function test_tahap_1_menolak_kata_cadangan_walau_huruf_kapital(string $subdomain): void
    {
        $response = $this->post('/register-tenant', $this->stepOnePayload($subdomain));

        $response->assertSessionHasErrors('subdomain');
        $this->assertDatabaseMissing('clients', ['subdomain' => strtolower($subdomain)]);
        $this->assertGuest();
    }

    #[DataProvider('duplicateSubdomainProvider')]
    public function test_tahap_1_menolak_subdomain_yang_sudah_dipakai_walau_huruf_kapital(string $subdomain): void
    {
        $this->existingTenant();

        $response = $this->post('/register-tenant', $this->stepOnePayload($subdomain));

        $response->assertSessionHasErrors('subdomain');
        $this->assertSame(1, Client::where('subdomain', 'babyrental')->count());
    }

    public function test_tahap_1_menyimpan_subdomain_huruf_kapital_dalam_bentuk_lowercase(): void
    {
        $response = $this->post('/register-tenant', $this->stepOnePayload('TokoBaru'));

        $response->assertRedirect('/login');
        $this->assertDatabaseHas('clients', ['subdomain' => 'tokobaru']);
        $this->assertDatabaseMissing('clients', ['subdomain' => 'TokoBaru']);
    }

    #[DataProvider('duplicateSubdomainProvider')]
    public function test_tahap_2_menolak_subdomain_duplikat_walau_huruf_kapital(string $subdomain): void
    {
        $this->existingTenant();

        $response = $this->withSession([
            'tenant_registration.account' => [
                'username' => 'ujicase',
                'email' => 'ujicase@example.com',
                'password' => bcrypt('password123'),
                'plan' => 'starter',
            ],
        ])->post('/register-tenant', [
            'business_name' => 'Toko Uji Case',
            'subdomain' => $subdomain,
            'description' => 'Toko sewa alat pesta.',
            'owner_name' => 'Pemilik Toko',
            'phone' => '081234567890',
            'address' => 'Jl. Contoh No. 1 Malang',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertSessionHasErrors('subdomain');
        $this->assertDatabaseMissing('users', ['email' => 'ujicase@example.com']);
        $this->assertSame(1, Client::where('subdomain', 'babyrental')->count());
    }

    public function test_owner_tidak_bisa_mengubah_subdomain_tenant_menjadi_kata_cadangan_huruf_kapital(): void
    {
        $client = $this->existingTenant();

        User::factory()->create([
            'role' => 'admin_rental',
            'status' => 'aktif',
            'client_id' => $client->id,
            'email' => 'admin.babyrental@example.com',
        ]);

        $owner = User::factory()->create([
            'role' => 'owner',
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($owner)->put('/owner/tenants/'.$client->id, [
            'business_name' => 'Baby Rental Studio',
            'subdomain' => 'Admin',
            'description' => 'Sewa perlengkapan bayi.',
            'theme_color' => '#F97316',
            'admin_name' => 'Admin Baby Rental',
            'admin_email' => 'admin.babyrental@example.com',
            'admin_phone' => '081234567890',
        ]);

        $response->assertSessionHasErrors('subdomain');
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'subdomain' => 'babyrental']);
        $this->assertDatabaseMissing('clients', ['subdomain' => 'admin']);
    }

    public function test_owner_tidak_bisa_mengubah_subdomain_tenant_menjadi_duplikat_huruf_kapital(): void
    {
        $client = $this->existingTenant();

        Client::create([
            'business_name' => 'Toko Lain',
            'description' => 'Toko lain.',
            'subdomain' => 'tokolain',
            'status' => 'aktif',
        ]);

        User::factory()->create([
            'role' => 'admin_rental',
            'status' => 'aktif',
            'client_id' => $client->id,
            'email' => 'admin.babyrental@example.com',
        ]);

        $owner = User::factory()->create([
            'role' => 'owner',
            'status' => 'aktif',
        ]);

        $response = $this->actingAs($owner)->put('/owner/tenants/'.$client->id, [
            'business_name' => 'Baby Rental Studio',
            'subdomain' => 'TokoLain',
            'description' => 'Sewa perlengkapan bayi.',
            'theme_color' => '#F97316',
            'admin_name' => 'Admin Baby Rental',
            'admin_email' => 'admin.babyrental@example.com',
            'admin_phone' => '081234567890',
        ]);

        $response->assertSessionHasErrors('subdomain');
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'subdomain' => 'babyrental']);
    }

    public function test_normalizer_merapikan_spasi_dan_huruf_kapital(): void
    {
        $this->assertSame('babyrental', SubdomainNormalizer::normalize('  BabyRental  '));
        $this->assertSame('toko-baru', SubdomainNormalizer::normalize('Toko-Baru'));
        $this->assertSame('', SubdomainNormalizer::normalize('   '));
        $this->assertSame('', SubdomainNormalizer::normalize(null));
        $this->assertSame('', SubdomainNormalizer::normalize(['array']));
    }
}
