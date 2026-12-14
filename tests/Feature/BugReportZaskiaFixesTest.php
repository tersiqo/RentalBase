<?php

namespace Tests\Feature;

use App\Livewire\Customer\AddToCartModal;
use App\Livewire\Customer\CartIcon;
use App\Livewire\Customer\CartPage;
use App\Livewire\Customer\ProductCatalog;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Client;
use App\Models\EquipmentUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemUnit;
use App\Models\Product;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class BugReportZaskiaFixesTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;
    private User $customer;
    private User $admin;
    private Category $catStroller;
    private Category $catCarSeat;
    private Product $stroller;
    private Product $carSeat;
    private EquipmentUnit $strollerUnit;
    private EquipmentUnit $carSeatUnit;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->client = Client::create([
            'business_name' => 'Baby Rental Studio',
            'subdomain' => 'babyrental',
            'status' => 'aktif',
        ]);

        $this->customer = User::create([
            'name' => 'Zaskia Customer',
            'email' => 'zaskia.customer@example.com',
            'password' => bcrypt('password123'),
            'role' => 'customer',
            'status' => 'aktif',
        ]);

        $this->admin = User::create([
            'client_id' => $this->client->id,
            'name' => 'Admin Toko',
            'email' => 'admin.toko@example.com',
            'password' => bcrypt('password123'),
            'role' => 'admin_rental',
            'status' => 'aktif',
        ]);

        $this->catStroller = Category::forceCreate([
            'client_id' => $this->client->id,
            'name' => 'Stroller',
            'slug' => 'stroller',
        ]);

        $this->catCarSeat = Category::forceCreate([
            'client_id' => $this->client->id,
            'name' => 'Car Seat',
            'slug' => 'car-seat',
        ]);

        $this->stroller = Product::create([
            'client_id' => $this->client->id,
            'category_id' => $this->catStroller->id,
            'name' => 'Stroller Babyzen YOYO2',
            'slug' => 'stroller-babyzen-yoyo2',
            'rental_price_per_day' => 150000,
            'deposit_fee' => 0,
            'status' => 'aktif',
        ]);

        $this->carSeat = Product::create([
            'client_id' => $this->client->id,
            'category_id' => $this->catCarSeat->id,
            'name' => 'Car Seat Joie Spin 360',
            'slug' => 'car-seat-joie-spin-360',
            'rental_price_per_day' => 125000,
            'deposit_fee' => 0,
            'status' => 'aktif',
        ]);

        $this->strollerUnit = EquipmentUnit::create([
            'client_id' => $this->client->id,
            'product_id' => $this->stroller->id,
            'unit_code' => 'UNIT-STR-01',
            'status' => 'tersedia',
            'condition' => 'baik',
        ]);

        $this->carSeatUnit = EquipmentUnit::create([
            'client_id' => $this->client->id,
            'product_id' => $this->carSeat->id,
            'unit_code' => 'UNIT-CRS-01',
            'status' => 'tersedia',
            'condition' => 'baik',
        ]);
    }

    /**
     * BUG-05-002: Selecting a category tab resets search input so products in that category are displayed.
     */
    public function test_bug_05_002_selecting_category_resets_search_input(): void
    {
        $categories = Category::where('client_id', $this->client->id)->get();

        Livewire::actingAs($this->customer)
            ->test(ProductCatalog::class, ['client' => $this->client, 'categories' => $categories])
            ->set('search', 'Car Seat')
            ->assertSee('Car Seat Joie Spin 360')
            ->set('selectedCategory', $this->catStroller->id)
            ->assertSet('search', '')
            ->assertSee('Stroller Babyzen YOYO2');
    }

    /**
     * BUG-06-004: Authenticated customer cart persists in database after logout and re-login.
     */
    public function test_bug_06_004_cart_persists_in_database_after_logout_and_relogin(): void
    {
        $start = now()->addDays(2)->format('Y-m-d');
        $end = now()->addDays(4)->format('Y-m-d');

        Livewire::actingAs($this->customer)
            ->test(AddToCartModal::class, ['product' => $this->stroller])
            ->call('confirm', $start, $end, 1)
            ->assertDispatched('cart-updated');

        $this->assertDatabaseHas('carts', [
            'user_id' => $this->customer->id,
            'client_id' => $this->client->id,
        ]);

        $this->assertDatabaseHas('cart_items', [
            'product_id' => $this->stroller->id,
            'quantity' => 1,
        ]);

        // Simulate logout (session cleared)
        session()->flush();
        $this->assertEmpty(session()->get('cart', []));

        // Re-login and verify cart is restored from database
        Livewire::actingAs($this->customer)
            ->test(CartPage::class, ['subdomain' => $this->client->subdomain])
            ->assertSee('Stroller Babyzen YOYO2');

        Livewire::actingAs($this->customer)
            ->test(CartIcon::class, ['client' => $this->client])
            ->assertSet('count', 1);
    }

    /**
     * BUG-07-005: Checkout strictly requires 16-digit numeric NIK and rejects letters or short numbers.
     */
    public function test_bug_07_005_checkout_rejects_non_numeric_or_non_16_digit_nik(): void
    {
        $start = now()->addDays(2)->format('Y-m-d');
        $end = now()->addDays(4)->format('Y-m-d');
        $hash = CartService::makeHash($this->stroller->id, $start, $end);

        $this->actingAs($this->customer);
        CartService::putCart([
            $hash => [
                'hash' => $hash,
                'client_id' => $this->client->id,
                'product_id' => $this->stroller->id,
                'name' => $this->stroller->name,
                'price' => 150000,
                'deposit_fee' => 0,
                'main_image' => null,
                'start_date' => $start,
                'end_date' => $end,
                'duration_days' => 2,
                'quantity' => 1,
                'subtotal' => 300000,
            ],
        ]);

        $response = $this->actingAs($this->customer)->post(route('customer.checkout.store', ['subdomain' => $this->client->subdomain]), [
            'selected_hashes' => [$hash],
            'items' => [$hash => ['quantity' => 1]],
            'start_date' => $start,
            'end_date' => $end,
            'rental_time' => '10:00',
            'shipping_address' => 'Jl. Soekarno Hatta No. 9, Malang',
            'shipping_method' => Order::SHIPPING_KURIR,
            'full_name' => 'Zaskia Customer',
            'identity_number' => 'KTPASAL123456789',
            'identity_address' => 'Jl. Soekarno Hatta No. 9, Malang',
            'identity_document_image' => UploadedFile::fake()->image('ktp.jpg'),
            'face_image' => UploadedFile::fake()->image('selfie.jpg'),
            'terms' => '1',
            'pdp_agreement' => '1',
        ]);

        $response->assertSessionHasErrors('identity_number');
    }

    /**
     * BUG-07-002: Checkout rejects rental_time outside store operating hours (08:00 - 21:00 WIB).
     */
    public function test_bug_07_002_checkout_rejects_rental_time_outside_operating_hours(): void
    {
        $start = now()->addDays(2)->format('Y-m-d');
        $end = now()->addDays(4)->format('Y-m-d');
        $hash = CartService::makeHash($this->stroller->id, $start, $end);

        $this->actingAs($this->customer);
        CartService::putCart([
            $hash => [
                'hash' => $hash,
                'client_id' => $this->client->id,
                'product_id' => $this->stroller->id,
                'name' => $this->stroller->name,
                'price' => 150000,
                'deposit_fee' => 0,
                'main_image' => null,
                'start_date' => $start,
                'end_date' => $end,
                'duration_days' => 2,
                'quantity' => 1,
                'subtotal' => 300000,
            ],
        ]);

        foreach (['23:00', '00:30', '07:59', '21:01'] as $invalidTime) {
            $response = $this->actingAs($this->customer)->post(route('customer.checkout.store', ['subdomain' => $this->client->subdomain]), [
                'selected_hashes' => [$hash],
                'items' => [$hash => ['quantity' => 1]],
                'start_date' => $start,
                'end_date' => $end,
                'rental_time' => $invalidTime,
                'shipping_address' => 'Jl. Soekarno Hatta No. 9, Malang',
                'shipping_method' => Order::SHIPPING_KURIR,
                'full_name' => 'Zaskia Customer',
                'identity_number' => '3573010101900001',
                'identity_address' => 'Jl. Soekarno Hatta No. 9, Malang',
                'identity_document_image' => UploadedFile::fake()->image('ktp.jpg'),
                'face_image' => UploadedFile::fake()->image('selfie.jpg'),
                'terms' => '1',
                'pdp_agreement' => '1',
            ]);

            $response->assertSessionHasErrors('rental_time');
        }
    }

    /**
     * BUG-07-004: Temporary uploaded KTP/Selfie files survive reload and allow completing checkout without re-uploading.
     */
    public function test_bug_07_004_temp_identity_upload_persists_across_reload_and_completes_checkout(): void
    {
        $start = now()->addDays(2)->format('Y-m-d');
        $end = now()->addDays(4)->format('Y-m-d');
        $hash = CartService::makeHash($this->stroller->id, $start, $end);

        $this->actingAs($this->customer);
        CartService::putCart([
            $hash => [
                'hash' => $hash,
                'client_id' => $this->client->id,
                'product_id' => $this->stroller->id,
                'name' => $this->stroller->name,
                'price' => 150000,
                'deposit_fee' => 0,
                'main_image' => null,
                'start_date' => $start,
                'end_date' => $end,
                'duration_days' => 2,
                'quantity' => 1,
                'subtotal' => 300000,
            ],
        ]);

        // Upload KTP and Selfie via temp endpoint
        $ktpRes = $this->actingAs($this->customer)->postJson(
            route('customer.checkout.temp-identity.upload', ['subdomain' => $this->client->subdomain]),
            ['type' => 'ktp', 'file' => UploadedFile::fake()->image('ktp.jpg')]
        );
        $ktpRes->assertOk()->assertJson(['ok' => true, 'type' => 'ktp']);

        $selfieRes = $this->actingAs($this->customer)->postJson(
            route('customer.checkout.temp-identity.upload', ['subdomain' => $this->client->subdomain]),
            ['type' => 'selfie', 'file' => UploadedFile::fake()->image('selfie.jpg')]
        );
        $selfieRes->assertOk()->assertJson(['ok' => true, 'type' => 'selfie']);

        // Reload checkout page and confirm temp preview URLs are passed to view
        $pageRes = $this->actingAs($this->customer)->get(route('customer.checkout', ['subdomain' => $this->client->subdomain]));
        $pageRes->assertOk();
        $this->assertNotEmpty($pageRes->viewData('tempKtpUrl'));
        $this->assertNotEmpty($pageRes->viewData('tempSelfieUrl'));

        // Submit checkout without re-sending file inputs -> uses saved temp files
        $storeRes = $this->actingAs($this->customer)->post(route('customer.checkout.store', ['subdomain' => $this->client->subdomain]), [
            'selected_hashes' => [$hash],
            'items' => [$hash => ['quantity' => 1]],
            'start_date' => $start,
            'end_date' => $end,
            'rental_time' => '10:00',
            'shipping_address' => 'Jl. Soekarno Hatta No. 9, Malang',
            'shipping_method' => Order::SHIPPING_KURIR,
            'full_name' => 'Zaskia Customer',
            'identity_number' => '3573010101900001',
            'identity_address' => 'Jl. Soekarno Hatta No. 9, Malang',
            'terms' => '1',
            'pdp_agreement' => '1',
        ]);

        $order = Order::where('user_id', $this->customer->id)->latest('id')->first();
        $this->assertNotNull($order);
        $storeRes->assertRedirect(route('customer.orders.show', $order->id));
        $this->assertDatabaseHas('identity_guarantees', [
            'order_id' => $order->id,
            'identity_number' => '3573010101900001',
        ]);
    }

    /**
     * BUG-10-004: DamageCaseController rejects creating a damage case with an equipment unit not allocated to the order.
     */
    public function test_bug_10_004_damage_case_rejects_mismatched_equipment_unit(): void
    {
        $order = Order::create([
            'client_id' => $this->client->id,
            'user_id' => $this->customer->id,
            'order_number' => 'ORD-DMG-TEST-01',
            'duration_days' => 2,
            'total_amount' => 300000,
            'shipping_address' => 'Jl. Soekarno Hatta No. 9, Malang',
            'status' => 'dikembalikan',
            'rental_start_date' => now()->subDays(3),
            'rental_end_date' => now()->subDay(),
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->stroller->id,
            'quantity' => 1,
            'price_per_day' => 150000,
            'subtotal' => 300000,
        ]);

        OrderItemUnit::create([
            'order_item_id' => $item->id,
            'equipment_unit_id' => $this->strollerUnit->id,
        ]);

        // Attempt to create damage case using Car Seat unit instead of allocated Stroller unit
        $response = $this->actingAs($this->admin)->post(route('admin.damage-cases.store'), [
            'order_id' => $order->id,
            'equipment_unit_id' => $this->carSeatUnit->id,
            'description' => 'Kerusakan pada bagian handle unit yang salah.',
            'repair_cost' => 50000,
            'fine_amount' => 0,
        ]);

        $response->assertSessionHasErrors('equipment_unit_id');
        $this->assertDatabaseCount('damage_cases', 0);
    }

    /**
     * BUG-08-003 & BUG-09-008: Order detail view renders payment proof preview UI and dismissible auto-dismiss flash alerts/toasts.
     */
    public function test_bug_08_003_and_09_008_order_detail_renders_preview_and_dismissible_alerts(): void
    {
        $order = Order::create([
            'client_id' => $this->client->id,
            'user_id' => $this->customer->id,
            'order_number' => 'ORD-UI-TEST-01',
            'duration_days' => 2,
            'total_amount' => 300000,
            'shipping_address' => 'Jl. Soekarno Hatta No. 9, Malang',
            'status' => 'menunggu_pembayaran',
            'rental_start_date' => now()->addDay(),
            'rental_end_date' => now()->addDays(3),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->stroller->id,
            'quantity' => 1,
            'price_per_day' => 150000,
            'subtotal' => 300000,
        ]);

        $response = $this->actingAs($this->customer)
            ->withSession(['success' => 'Pesanan berhasil dibuat!'])
            ->get(route('customer.orders.show', $order->id));

        $response->assertOk();
        $response->assertSee('Pilih File Bukti Transfer');
        $response->assertSee('Preview Bukti Transfer', false);
        $response->assertSee('aria-label="Tutup notifikasi"', false);
        $response->assertSee('aria-label="Tutup toast"', false);
        $response->assertSee('setTimeout(() => show = false, 4000)', false);
    }
}
