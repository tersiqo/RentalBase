<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientRegistration;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_form_is_accessible(): void
    {
        $response = $this->get('/register-tenant');

        $response->assertStatus(200);
        $response->assertSee('Pendaftaran admin rental');
    }

    public function test_setup_tenant_saves_data_and_redirects_to_theme_setup_on_register_tenant(): void
    {
        $this->withoutVite();

        $user = User::create([
            'name' => 'johndoe',
            'email' => 'john@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $response = $this->actingAs($user)->post('/register-tenant', [
            'business_name' => 'Rental Maju Jaya',
            'subdomain' => 'majujaya',
            'description' => 'Toko sewa alat pesta',
            'owner_name' => 'John Doe',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10 Jakarta',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        // Must redirect to /register-tenant (staying on register-tenant URL)
        $response->assertRedirect('/register-tenant');

        // User must still be authenticated with status pending_setup
        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertEquals('pending_setup', $user->status);

        // Data tahap 2 belum masuk antrean Owner: tetap draft/pending_setup
        $this->assertDatabaseHas('clients', [
            'business_name' => 'Rental Maju Jaya',
            'subdomain' => 'majujaya',
            'status' => 'pending_setup',
        ]);

        // Visiting /register-tenant now shows setup-theme
        $themePage = $this->actingAs($user)->get('/register-tenant');
        $themePage->assertStatus(200);
        $themePage->assertSee('Personalisasi toko Anda');

        // Now submit theme setup
        $themeResponse = $this->actingAs($user)->post('/register-tenant', [
            'theme_color' => '#FF9F43',
        ]);

        // Must redirect to /register-tenant (proceeds to payment step)
        $themeResponse->assertRedirect('/register-tenant');

        // User is still authenticated with status pending_setup
        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertEquals('pending_setup', $user->status);

        // Client theme_color is updated
        $this->assertDatabaseHas('clients', [
            'id' => $user->client_id,
            'theme_color' => '#FF9F43',
        ]);

        // Visiting /register-tenant now shows payment / confirmation page for free starter plan
        $paymentPage = $this->actingAs($user)->get('/register-tenant');
        $paymentPage->assertStatus(200);
        $paymentPage->assertSee('Konfirmasi Pendaftaran');
        $paymentPage->assertSee('Paket Starter Anda aktif bebas biaya');
        $paymentPage->assertSee('Kirim Pengajuan Toko');

        // Now submit payment for starter (no payment_proof required)
        $paymentResponse = $this->actingAs($user)->post('/register-tenant', [
            'action_step' => 'payment',
        ]);

        // Must redirect to /register-tenant
        $paymentResponse->assertRedirect('/register-tenant');

        // User is now logged out and status updated to menunggu_verifikasi
        $this->assertGuest();
        $user->refresh();
        $this->assertEquals('menunggu_verifikasi', $user->status);

        // Subscription and ClientRegistration have payment_status gratis and payment_proof null
        $subscription = Subscription::where('client_id', $user->client_id)->first();
        $this->assertNotNull($subscription);
        $this->assertNull($subscription->payment_proof);
        $this->assertEquals('gratis', $subscription->payment_status);
        $this->assertEquals('menunggu_verifikasi', $subscription->status);

        $clientReg = ClientRegistration::where('admin_email', $user->email)->first();
        $this->assertNotNull($clientReg);
        $this->assertNull($clientReg->payment_proof);
        $this->assertEquals('gratis', $clientReg->payment_status);
        $this->assertEquals('menunggu_verifikasi', $clientReg->status);

        // Visiting /register-tenant now shows waiting page
        $waitingPage = $this->get('/register-tenant');
        $waitingPage->assertStatus(200);
        $waitingPage->assertSee('Menunggu Verifikasi');

        // Visiting home page clears waiting state
        $homePage = $this->get('/');
        $homePage->assertStatus(200);

        // Visiting /register-tenant again after home shows the initial registration form
        $freshRegisterPage = $this->get('/register-tenant');
        $freshRegisterPage->assertStatus(200);
        $freshRegisterPage->assertSee('Pendaftaran admin rental');
    }

    public function test_direct_professional_registration_without_proof_is_rejected(): void
    {
        $response = $this->postJson('/register-tenant', [
            'username' => 'bypassprofessional',
            'email' => 'bypass-professional@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'business_name' => 'Professional Bypass Rental',
            'subdomain' => 'professionalbypass',
            'description' => 'Percobaan bypass paket profesional',
            'phone' => '081298765432',
            'address' => 'Bandung',
            'plan_name' => 'professional',
            'terms' => '1',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('registration_flow');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'bypass-professional@example.com']);
        $this->assertDatabaseMissing('clients', ['subdomain' => 'professionalbypass']);
        $this->assertDatabaseMissing('client_registrations', ['subdomain' => 'professionalbypass']);
        $this->assertDatabaseMissing('subscriptions', ['plan_name' => 'professional']);
    }

    public function test_setup_theme_restores_saved_custom_color_when_returning_from_payment(): void
    {
        $this->withoutVite();

        $client = Client::create([
            'business_name' => 'Toko Warna Custom',
            'subdomain' => 'tokowarnacustom',
            'status' => 'pending_setup',
            'theme_color' => '#12AB34',
        ]);

        $admin = User::factory()->create([
            'client_id' => $client->id,
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $response = $this->actingAs($admin)->get('/register-tenant?step=theme');

        $response->assertOk();
        $response->assertViewIs('auth.setup-theme');
        $response->assertSee('12AB34');
    }

    public function test_logout_still_cleans_up_an_unfinished_new_registration(): void
    {
        $client = Client::create([
            'business_name' => 'Toko Belum Selesai',
            'subdomain' => 'tokobelumselesai',
            'status' => 'pending_setup',
        ]);

        $user = User::create([
            'name' => 'draftlogout',
            'email' => 'draft-logout@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'client_id' => $client->id,
            'status' => 'pending_setup',
        ]);

        $subscription = Subscription::create([
            'client_id' => $client->id,
            'plan_name' => 'starter',
            'price' => 0,
            'billing_cycle' => 'monthly',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'status' => 'pending_setup',
        ]);

        $registration = ClientRegistration::create([
            'business_name' => 'Toko Belum Selesai',
            'subdomain' => 'tokobelumselesai',
            'plan_name' => 'starter',
            'admin_name' => 'Draft Logout',
            'admin_email' => $user->email,
            'admin_password' => $user->password,
            'status' => 'pending_setup',
            'payment_status' => 'gratis',
        ]);

        $this->actingAs($user)->post('/logout')->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('clients', ['id' => $client->id]);
        $this->assertDatabaseMissing('subscriptions', ['id' => $subscription->id]);
        $this->assertDatabaseMissing('client_registrations', ['id' => $registration->id]);
    }

    public function test_setup_stage_does_not_enter_owner_verification_queue(): void
    {
        $this->withoutVite();

        $user = User::create([
            'name' => 'draftadmin',
            'email' => 'draft@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $response = $this->actingAs($user)->post('/register-tenant', [
            'business_name' => 'Toko Draft Tidak Lengkap',
            'subdomain' => 'draftbelumlengkap',
            'description' => 'Pendaftaran masih tahap setup',
            'owner_name' => 'Draft Admin',
            'phone' => '081234567890',
            'address' => 'Jl. Draft No. 1',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertRedirect('/register-tenant');

        $this->assertDatabaseHas('client_registrations', [
            'subdomain' => 'draftbelumlengkap',
            'status' => 'pending_setup',
        ]);

        $owner = User::create([
            'name' => 'Owner Queue Test',
            'email' => 'owner-queue@example.com',
            'password' => Hash::make('password123'),
            'role' => 'owner',
            'status' => 'aktif',
        ]);

        $this->actingAs($owner)->get('/owner/registrations')
            ->assertOk()
            ->assertDontSee('Toko Draft Tidak Lengkap');
    }

    public function test_failed_validation_does_not_redirect_to_login_and_preserves_input(): void
    {
        $user = User::create([
            'name' => 'johndoe',
            'email' => 'john@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $response = $this->actingAs($user)->post('/register-tenant', [
            'business_name' => '', // missing required
            'subdomain' => 'majujaya',
            'description' => 'Toko sewa alat pesta',
            'owner_name' => 'John Doe',
            'phone' => '081234567890',
            'address' => 'Jl. Merdeka No. 10 Jakarta',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertSessionHasErrors(['business_name']);
        $this->assertDatabaseMissing('clients', [
            'subdomain' => 'majujaya',
        ]);
    }

    public function test_login_view_displays_success_flash_message(): void
    {
        $response = $this->withSession([
            'success' => 'Pendaftaran berhasil diajukan. Silakan tunggu verifikasi dari Owner. Informasi persetujuan akan dikirimkan melalui email Anda.',
        ])->get('/login');

        $response->assertStatus(200);
        $response->assertSee('Pendaftaran berhasil diajukan. Silakan tunggu verifikasi dari Owner. Informasi persetujuan akan dikirimkan melalui email Anda.');
    }

    public function test_unverified_user_attempting_login_stays_at_login_with_status_message(): void
    {
        User::create([
            'name' => 'johndoe',
            'email' => 'john@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'menunggu_verifikasi',
        ]);

        $response = $this->post('/login', [
            'email' => 'john@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('info');
        $this->assertGuest();
    }

    public function test_waiting_verification_route_redirects_to_login(): void
    {
        $response = $this->get('/waiting-verification');

        $response->assertRedirect('/login');
    }

    public function test_setup_tenant_saves_logo_to_both_client_and_user_avatar(): void
    {
        Storage::fake('public');

        $user = User::create([
            'name' => 'johndoe',
            'email' => 'john@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $file = \Illuminate\Http\UploadedFile::fake()->create('logo.png', 100, 'image/png');

        $response = $this->actingAs($user)->post('/register-tenant', [
            'business_name' => 'Rental Kamera Cepat',
            'subdomain' => 'kameracepat',
            'description' => 'Sewa kamera kilat',
            'logo' => $file,
            'owner_name' => 'John Doe',
            'phone' => '081234567890',
            'address' => 'Jl. Sudirman No. 1',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertRedirect('/register-tenant');

        $client = Client::where('subdomain', 'kameracepat')->first();
        $this->assertNotNull($client);
        $this->assertNotNull($client->logo);
        /** @var \Illuminate\Filesystem\FilesystemAdapter $storage */
        $storage = Storage::disk('public');
        $storage->assertExists((string) $client->logo);

        $user->refresh();
        $this->assertEquals($client->logo, $user->avatar);
    }

    public function test_direct_registration_with_logo_is_still_rejected(): void
    {
        Storage::fake('public');

        $file = \Illuminate\Http\UploadedFile::fake()->create('logo.png', 100, 'image/png');

        $response = $this->post('/register-tenant', [
            'username' => 'suryaadmin',
            'email' => 'surya@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'business_name' => 'Surya Rental',
            'subdomain' => 'suryarental',
            'description' => 'Sewa alat outdoor',
            'logo' => $file,
            'phone' => '081234567891',
            'address' => 'Jl. Pahlawan No. 2',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'surya@example.com']);
        $this->assertDatabaseMissing('clients', ['subdomain' => 'suryarental']);
    }

    public function test_direct_registration_with_duplicate_subdomain_is_rejected_before_validation(): void
    {
        Client::create([
            'business_name' => 'Existing Rental',
            'subdomain' => 'suryarental',
            'status' => 'aktif',
        ]);

        $response = $this->postJson('/register-tenant', [
            'username' => 'suryaadmin2',
            'email' => 'surya2@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'business_name' => 'Surya Rental Baru',
            'subdomain' => 'suryarental',
            'description' => 'Sewa alat outdoor',
            'phone' => '081234567891',
            'address' => 'Jl. Pahlawan No. 2',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('registration_flow');
        $this->assertDatabaseMissing('users', ['email' => 'surya2@example.com']);
    }

    public function test_direct_registration_rejects_existing_email_case_too(): void
    {
        User::create([
            'name' => 'existinguser',
            'email' => 'surya@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'aktif',
        ]);

        $response = $this->postJson('/register-tenant', [
            'username' => 'suryabaru',
            'email' => 'surya@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'business_name' => 'Surya Rental Unik',
            'subdomain' => 'suryarentalunik',
            'phone' => '081234567891',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('registration_flow');
    }

    public function test_direct_registration_rejects_password_mismatch_before_creation(): void
    {
        $response = $this->postJson('/register-tenant', [
            'username' => 'suryabaru',
            'email' => 'surya.valid@example.com',
            'password' => 'password123',
            'password_confirmation' => 'mismatched123',
            'business_name' => 'Surya Rental Unik',
            'subdomain' => 'suryarentalunik',
            'phone' => '081234567891',
            'plan_name' => 'starter',
            'terms' => '1',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('registration_flow');
        $this->assertDatabaseMissing('users', ['email' => 'surya.valid@example.com']);
    }

    public function test_tc_int_mod01_001_registration_page_is_publicly_accessible(): void
    {
        $response = $this->get('/register-tenant');

        $response->assertStatus(200);
        $response->assertSee('Pendaftaran admin rental');
    }

    public function test_tc_int_mod01_002_step_one_tenant_registration_stores_account_in_session(): void
    {
        $payload = [
            'username' => 'newrentalowner',
            'email' => 'newowner@testrental.id',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'plan' => 'business',
        ];

        $response = $this->post('/register-tenant', $payload);

        $response->assertRedirect('/register-tenant');
        $response->assertSessionHas('tenant_registration.account');
        $this->assertEquals('newowner@testrental.id', session('tenant_registration.account')['email']);
    }

    public function test_tc_int_mod01_003_step_one_validation_fails_on_invalid_credentials(): void
    {
        $payload = [
            'username' => 'owner',
            'email' => 'bukan-email',
            'password' => '123',
            'password_confirmation' => '456',
        ];

        $response = $this->post('/register-tenant', $payload);

        $response->assertSessionHasErrors(['email', 'password']);
    }

    public function test_tc_int_mod01_004_full_tenant_setup_creates_client_and_registration_record(): void
    {
        $user = User::create([
            'name' => 'calonowner',
            'email' => 'calonowner@rentalsetup.test',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $payload = [
            'business_name' => 'Maju Rental Abadi',
            'subdomain' => 'majurental',
            'description' => 'Sewa alat proyek konstruksi',
            'owner_name' => 'Haji Lulung',
            'phone' => '081233445566',
            'address' => 'Jl. Kebon Jeruk No. 5',
            'plan_name' => 'starter',
            'terms' => '1',
        ];

        $response = $this->actingAs($user)->post('/register-tenant', $payload);

        $response->assertRedirect('/register-tenant');
        $this->assertDatabaseHas('clients', [
            'business_name' => 'Maju Rental Abadi',
            'subdomain' => 'majurental',
            'status' => 'pending_setup',
        ]);
        $this->assertDatabaseHas('client_registrations', [
            'subdomain' => 'majurental',
            'admin_email' => 'calonowner@rentalsetup.test',
            'status' => 'pending_setup',
        ]);
    }

    public function test_tc_int_mod01_005_setup_tenant_fails_with_duplicate_subdomain(): void
    {
        Client::create([
            'business_name' => 'Kamera Jaya Rental',
            'subdomain' => 'kamerajaya',
            'status' => 'aktif',
        ]);

        $user = User::create([
            'name' => 'duplicator',
            'email' => 'duplicator@rentalsetup.test',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        $payload = [
            'business_name' => 'Kamera Kembar',
            'subdomain' => 'kamerajaya',
            'description' => 'Toko duplikat',
            'owner_name' => 'Bambang',
            'phone' => '081233445577',
            'address' => 'Jl. Merdeka',
            'plan_name' => 'starter',
            'terms' => '1',
        ];

        $response = $this->actingAs($user)->post('/register-tenant', $payload);

        $response->assertSessionHasErrors(['subdomain']);
    }

    public function test_paid_package_requires_payment_proof_upload(): void
    {
        $this->withoutVite();

        $user = User::create([
            'name' => 'bizowner',
            'email' => 'bizowner@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        // Step 1: Info with business plan
        $this->actingAs($user)->post('/register-tenant', [
            'business_name' => 'Rental Bisnis Unggul',
            'subdomain' => 'bisnisunggul',
            'description' => 'Sewa perlengkapan bisnis',
            'owner_name' => 'Owner Bisnis',
            'phone' => '081299887766',
            'address' => 'Surabaya',
            'plan_name' => 'business',
            'terms' => '1',
        ]);

        // Step 2: Theme
        $this->actingAs($user)->post('/register-tenant', [
            'theme_color' => '#3B82F6',
        ]);

        // Step 3: Payment page displays upload form
        $paymentPage = $this->actingAs($user)->get('/register-tenant');
        $paymentPage->assertStatus(200);
        $paymentPage->assertSee('Konfirmasi Pembayaran');
        $paymentPage->assertSee('Unggah Bukti Pembayaran');

        // Submit without payment_proof fails validation
        $failResponse = $this->actingAs($user)->post('/register-tenant', [
            'action_step' => 'payment',
        ]);
        $failResponse->assertSessionHasErrors(['payment_proof']);

        // Submit with payment_proof succeeds
        $proofFile = \Illuminate\Http\UploadedFile::fake()->create('bukti_transfer.jpg', 100, 'image/jpeg');
        $paymentResponse = $this->actingAs($user)->post('/register-tenant', [
            'action_step' => 'payment',
            'payment_proof' => $proofFile,
        ]);

        $paymentResponse->assertRedirect('/register-tenant');
        $this->assertGuest();
        $user->refresh();
        $this->assertEquals('menunggu_verifikasi', $user->status);

        $subscription = Subscription::where('client_id', $user->client_id)->first();
        $this->assertNotNull($subscription);
        $this->assertNotNull($subscription->payment_proof);
        $this->assertEquals('menunggu', $subscription->payment_status);
        $this->assertEquals('menunggu_verifikasi', $subscription->status);

        $clientReg = ClientRegistration::where('admin_email', $user->email)->first();
        $this->assertNotNull($clientReg);
        $this->assertNotNull($clientReg->payment_proof);
        $this->assertEquals('menunggu', $clientReg->payment_status);
        $this->assertEquals('menunggu_verifikasi', $clientReg->status);
    }

    public function test_submit_payment_triggers_tenant_registration_submitted_and_notifies_owner(): void
    {
        Storage::fake('public');

        $owner = User::create([
            'name' => 'Super Owner',
            'email' => 'owner@platform.test',
            'password' => Hash::make('password123'),
            'role' => 'owner',
            'status' => 'aktif',
        ]);

        $client = Client::create([
            'business_name' => 'Rental Kamera Jogja',
            'subdomain' => 'kamerajogja',
            'status' => 'menunggu_verifikasi',
        ]);

        $user = User::create([
            'client_id' => $client->id,
            'name' => 'jogjaadmin',
            'email' => 'admin@kamerajogja.test',
            'password' => Hash::make('password123'),
            'role' => 'admin_rental',
            'status' => 'pending_setup',
        ]);

        ClientRegistration::create([
            'business_name' => 'Rental Kamera Jogja',
            'subdomain' => 'kamerajogja',
            'admin_name' => 'Jogja Admin',
            'admin_email' => $user->email,
            'admin_phone' => '081234567890',
            'admin_password' => $user->password,
            'plan_name' => 'starter',
            'status' => 'menunggu_verifikasi',
            'payment_status' => 'menunggu',
        ]);

        Subscription::create([
            'client_id' => $client->id,
            'plan_name' => 'starter',
            'max_products' => 10,
            'max_users' => 1,
            'price' => 50000,
            'billing_cycle' => 'monthly',
            'start_date' => now(),
            'end_date' => now()->addMonth(),
            'status' => 'menunggu_verifikasi',
            'payment_status' => 'menunggu',
        ]);

        $proofFile = \Illuminate\Http\UploadedFile::fake()->create('bukti_transfer.jpg', 100, 'image/jpeg');

        $response = $this->actingAs($user)->post('/register-tenant', [
            'action_step' => 'payment',
            'payment_proof' => $proofFile,
        ]);

        $response->assertRedirect('/register-tenant');

        // Notifikasi untuk Owner harus bertipe 'registration', client_id null (tidak bocor ke Admin Toko), dan mengarah ke owner.registrations.index
        $this->assertDatabaseHas('notifications', [
            'user_id' => $owner->id,
            'client_id' => null,
            'type' => 'registration',
            'title' => 'Pendaftaran Tenant Baru: Rental Kamera Jogja',
        ]);

        // Pastikan TIDAK ADA notifikasi bertipe 'subscription' atau 'Perpanjangan'
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $owner->id,
            'type' => 'subscription',
        ]);

        $notification = \App\Models\Notification::where('user_id', $owner->id)->where('type', 'registration')->first();
        $this->assertNotNull($notification);
        $this->assertEquals(route('owner.registrations.index'), $notification->owner_target_url);
    }
}
