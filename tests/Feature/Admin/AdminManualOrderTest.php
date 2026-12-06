<?php

namespace Tests\Feature\Admin;

use App\Jobs\CancelUnpaidOrderJob;
use App\Models\Category;
use App\Models\Client;
use App\Models\ClientPaymentMethod;
use App\Models\EquipmentUnit;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminManualOrderTest extends TestCase
{
    use RefreshDatabase;

    private Client $clientA;

    private Client $clientB;

    private User $adminA;

    private Product $productA;

    private Product $productB;

    private ClientPaymentMethod $paymentMethodA;

    private ClientPaymentMethod $paymentMethodB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        Queue::fake();

        $this->travelTo(Carbon::parse('2026-11-10 10:00:00'));

        $this->clientA = Client::create([
            'business_name' => 'Rental Studio A',
            'subdomain'     => 'studio-a',
            'status'        => 'aktif',
        ]);

        $this->clientB = Client::create([
            'business_name' => 'Rental Studio B',
            'subdomain'     => 'studio-b',
            'status'        => 'aktif',
        ]);

        $this->adminA = User::factory()->create([
            'client_id' => $this->clientA->id,
            'name'      => 'Admin Studio A',
            'role'      => 'admin_rental',
            'status'    => 'aktif',
        ]);

        $catA = Category::create([
            'client_id' => $this->clientA->id,
            'name'      => 'Kamera',
            'slug'      => 'kamera-a',
        ]);

        $catB = Category::create([
            'client_id' => $this->clientB->id,
            'name'      => 'Kamera B',
            'slug'      => 'kamera-b',
        ]);

        $this->productA = Product::create([
            'client_id'            => $this->clientA->id,
            'category_id'          => $catA->id,
            'name'                 => 'Sony A7 III',
            'slug'                 => 'sony-a7-iii',
            'rental_price_per_day' => 200000,
            'late_fee_per_hour'    => 20000,
            'status'               => 'aktif',
        ]);

        EquipmentUnit::create([
            'client_id'   => $this->clientA->id,
            'product_id'  => $this->productA->id,
            'unit_code'   => 'A7-001',
            'status'      => 'tersedia',
        ]);
        EquipmentUnit::create([
            'client_id'   => $this->clientA->id,
            'product_id'  => $this->productA->id,
            'unit_code'   => 'A7-002',
            'status'      => 'tersedia',
        ]);

        $this->productB = Product::create([
            'client_id'            => $this->clientB->id,
            'category_id'          => $catB->id,
            'name'                 => 'Canon R5',
            'slug'                 => 'canon-r5',
            'rental_price_per_day' => 300000,
            'late_fee_per_hour'    => 30000,
            'status'               => 'aktif',
        ]);

        $this->paymentMethodA = ClientPaymentMethod::create([
            'client_id'      => $this->clientA->id,
            'bank_name'      => 'BCA',
            'account_number' => '1234567890',
            'account_holder' => 'Studio A',
            'is_active'      => true,
        ]);

        $this->paymentMethodB = ClientPaymentMethod::create([
            'client_id'      => $this->clientB->id,
            'bank_name'      => 'Mandiri',
            'account_number' => '9876543210',
            'account_holder' => 'Studio B',
            'is_active'      => true,
        ]);
    }

    public function test_dashboard_and_orders_index_render_manual_order_trigger(): void
    {
        $dashboard = $this->actingAs($this->adminA)->get(route('admin.dashboard'));
        $dashboard->assertStatus(200);
        $dashboard->assertSee('Catat Reservasi Manual');
        $dashboard->assertSee('window.manualOrderModal');
        $dashboard->assertDontSee('Kelola Produk');

        $ordersIndex = $this->actingAs($this->adminA)->get(route('admin.orders.index'));
        $ordersIndex->assertStatus(200);
        $ordersIndex->assertSee('Catat Reservasi Manual');
        $ordersIndex->assertSee('window.manualOrderModal');
    }

    public function test_admin_can_create_cash_paid_manual_order_without_email_and_without_ktp(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'   => 'new',
            'customer_name'   => 'Budi Walkin',
            'customer_phone'  => '081234567899',
            'customer_email'  => '',
            'start_date'      => '2026-11-11',
            'end_date'        => '2026-11-13',
            'rental_time'     => '10:00',
            'items'           => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'shipping_method' => Order::SHIPPING_AMBIL_TOKO,
            'payment_status'  => 'cash_paid',
        ]);

        $order = Order::firstOrFail();
        $response->assertRedirect(route('admin.orders.show', $order->id));

        $this->assertEquals('siap_kirim', $order->status);
        $this->assertEquals(2, $order->duration_days);
        $this->assertEquals(400000, (float) $order->total_amount);
        $this->assertEquals('Ambil langsung di toko', $order->shipping_address);
        $this->assertCount(0, $order->payments);
        $this->assertNull($order->identityGuarantee);

        $customer = $order->user;
        $this->assertTrue($customer->isWalkinPlaceholderEmail());
        $this->assertEquals('- (Pelanggan Walk-in)', $customer->display_email);

        $detail = $this->actingAs($this->adminA)->get(route('admin.orders.show', $order->id));
        $detail->assertStatus(200);
        $detail->assertSee('- (Pelanggan Walk-in)');
        $detail->assertSee('Pembayaran Tunai / Langsung di Toko');
        $detail->assertDontSee($customer->email);
    }

    public function test_manual_order_reuses_existing_customer_with_same_phone(): void
    {
        $existingCustomer = User::factory()->create([
            'client_id' => null,
            'name'      => 'Siti Lama',
            'phone'     => '081999888777',
            'role'      => 'customer',
            'status'    => 'aktif',
        ]);

        $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'   => 'new',
            'customer_name'   => 'Siti Walkin',
            'customer_phone'  => '081999888777',
            'customer_email'  => '',
            'start_date'      => '2026-11-11',
            'end_date'        => '2026-11-12',
            'rental_time'     => '10:00',
            'items'           => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'shipping_method' => Order::SHIPPING_AMBIL_TOKO,
            'payment_status'  => 'cash_paid',
        ])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertEquals($existingCustomer->id, $order->user_id);
        $this->assertEquals(1, User::where('phone', '081999888777')->count());
    }

    public function test_admin_can_create_transfer_paid_manual_order_with_optional_ktp(): void
    {
        $proof = UploadedFile::fake()->image('proof.jpg', 600, 600);
        $ktpDoc = UploadedFile::fake()->image('ktp.jpg', 800, 500);
        $faceImg = UploadedFile::fake()->image('selfie.jpg', 600, 600);

        $response = $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'            => 'new',
            'customer_name'            => 'Andi Transfer',
            'customer_phone'           => '081311223344',
            'customer_email'           => 'andi@example.com',
            'start_date'               => '2026-11-11',
            'end_date'                 => '2026-11-14',
            'rental_time'              => '11:00',
            'items'                    => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'shipping_method'          => Order::SHIPPING_KURIR,
            'shipping_address'         => 'Jl. Soekarno Hatta No. 12, Malang',
            'payment_status'           => 'transfer_paid',
            'client_payment_method_id' => $this->paymentMethodA->id,
            'payment_proof'            => $proof,
            'attach_ktp'               => '1',
            'ktp_full_name'            => 'Andi Transfer',
            'ktp_identity_number'      => '3573011234567890',
            'ktp_identity_address'     => 'Jl. Soekarno Hatta No. 12, Malang',
            'ktp_document_image'       => $ktpDoc,
            'ktp_face_image'           => $faceImg,
        ]);

        $order = Order::firstOrFail();
        $response->assertRedirect(route('admin.orders.show', $order->id));

        $this->assertEquals('siap_kirim', $order->status);
        $this->assertEquals(600000, (float) $order->total_amount);

        $payment = $order->latestPayment;
        $this->assertNotNull($payment);
        $this->assertEquals('terverifikasi', $payment->status);
        $this->assertEquals($this->paymentMethodA->id, $payment->client_payment_method_id);

        $guarantee = $order->identityGuarantee;
        $this->assertNotNull($guarantee);
        $this->assertEquals('diverifikasi', $guarantee->status);
        $this->assertEquals('3573011234567890', $guarantee->identity_number);
    }

    public function test_unpaid_manual_order_sets_menunggu_pembayaran_and_dispatches_cancel_job(): void
    {
        $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'   => 'new',
            'customer_name'   => 'Rina Booking',
            'customer_phone'  => '081555666777',
            'start_date'      => '2026-11-11',
            'end_date'        => '2026-11-12',
            'rental_time'     => '12:00',
            'items'           => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'shipping_method' => Order::SHIPPING_AMBIL_TOKO,
            'payment_status'  => 'unpaid',
        ])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertEquals('menunggu_pembayaran', $order->status);
        Queue::assertPushed(CancelUnpaidOrderJob::class);
    }

    public function test_manual_order_blocks_stock_overbooking_and_cross_tenant_resources(): void
    {
        // Duplicate product rows exceeding available stock (2) -> must fail
        $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'   => 'new',
            'customer_name'   => 'Overbook Test',
            'customer_phone'  => '081777888999',
            'start_date'      => '2026-11-11',
            'end_date'        => '2026-11-12',
            'rental_time'     => '10:00',
            'items'           => [
                ['product_id' => $this->productA->id, 'quantity' => 2],
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'shipping_method' => Order::SHIPPING_AMBIL_TOKO,
            'payment_status'  => 'cash_paid',
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('orders', 0);

        // Cross-tenant product -> must fail
        $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'   => 'new',
            'customer_name'   => 'Cross Tenant',
            'customer_phone'  => '081777888999',
            'start_date'      => '2026-11-11',
            'end_date'        => '2026-11-12',
            'rental_time'     => '10:00',
            'items'           => [
                ['product_id' => $this->productB->id, 'quantity' => 1],
            ],
            'shipping_method' => Order::SHIPPING_AMBIL_TOKO,
            'payment_status'  => 'cash_paid',
        ])->assertSessionHasErrors('items');

        // Cross-tenant payment method -> must fail
        $this->actingAs($this->adminA)->post(route('admin.orders.manual.store'), [
            'customer_mode'            => 'new',
            'customer_name'            => 'Cross Payment',
            'customer_phone'           => '081777888999',
            'start_date'               => '2026-11-11',
            'end_date'                 => '2026-11-12',
            'rental_time'              => '10:00',
            'items'                    => [
                ['product_id' => $this->productA->id, 'quantity' => 1],
            ],
            'shipping_method'          => Order::SHIPPING_AMBIL_TOKO,
            'payment_status'           => 'transfer_paid',
            'client_payment_method_id' => $this->paymentMethodB->id,
            'payment_proof'            => UploadedFile::fake()->image('proof.jpg'),
        ])->assertSessionHasErrors('client_payment_method_id');
    }

    public function test_search_customers_and_check_availability_endpoints(): void
    {
        User::factory()->create([
            'client_id' => null,
            'name'      => 'Dewi Customer',
            'phone'     => '081200001111',
            'role'      => 'customer',
        ]);

        $custRes = $this->actingAs($this->adminA)->getJson(route('admin.orders.manual.customers', ['q' => '081200001111']));
        $custRes->assertOk()
            ->assertJsonFragment(['name' => 'Dewi Customer', 'phone' => '081200001111']);

        $availRes = $this->actingAs($this->adminA)->getJson(route('admin.orders.manual.availability', [
            'start_date'  => '2026-11-11',
            'end_date'    => '2026-11-13',
            'rental_time' => '10:00',
        ]));
        $availRes->assertOk();
        $this->assertEquals(2, $availRes->json('availability.' . $this->productA->id));
        $this->assertNull($availRes->json('availability.' . $this->productB->id));
    }
}
