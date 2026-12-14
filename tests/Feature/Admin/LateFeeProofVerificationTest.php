<?php

namespace Tests\Feature\Admin;

use App\Events\FineIssued;
use App\Events\ReturnAccepted;
use App\Models\Category;
use App\Models\Client;
use App\Models\EquipmentUnit;
use App\Models\IdentityGuarantee;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemUnit;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ReturnModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Regresi bug: tagihan denda keterlambatan otomatis ditandai lunas
 * tanpa verifikasi bukti transfer oleh Admin.
 *
 * Bukti pembayaran denda yang diunggah pelanggan harus diputuskan secara
 * eksplisit oleh admin (terima/tolak) sebelum pengembalian diselesaikan.
 */
class LateFeeProofVerificationTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private Client $otherClient;

    private User $admin;

    private User $customer;

    private Product $product;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:00'));

        $this->client = Client::create([
            'business_name' => 'Rental Denda Test',
            'subdomain' => 'rental-denda-test',
            'status' => 'aktif',
        ]);

        $this->otherClient = Client::create([
            'business_name' => 'Rental Lain',
            'subdomain' => 'rental-lain',
            'status' => 'aktif',
        ]);

        $this->admin = User::factory()->create([
            'client_id' => $this->client->id,
            'name' => 'Admin Denda',
            'role' => 'admin_rental',
            'status' => 'aktif',
        ]);

        $this->customer = User::factory()->create([
            'client_id' => null,
            'name' => 'Pelanggan Telat',
            'role' => 'customer',
            'status' => 'aktif',
        ]);

        $category = Category::create([
            'client_id' => $this->client->id,
            'name' => 'Perlengkapan Bayi',
            'slug' => 'perlengkapan-bayi',
        ]);

        $this->product = Product::create([
            'client_id' => $this->client->id,
            'category_id' => $category->id,
            'name' => 'Stroller Bayi',
            'slug' => 'stroller-bayi',
            'rental_price_per_day' => 100000,
            'late_fee_per_hour' => 10000,
            'status' => 'aktif',
        ]);
    }

    /**
     * Order terlambat dengan bukti denda "sembarang" yang belum diverifikasi.
     */
    private function createOrderWithPendingProof(?Client $client = null): Order
    {
        $client ??= $this->client;
        $this->seq++;

        $order = Order::create([
            'client_id' => $client->id,
            'user_id' => $this->customer->id,
            'order_number' => sprintf('ORD-DENDA-%03d', $this->seq),
            'rental_start_date' => now()->subDays(3),
            'rental_end_date' => now()->subHours(5),
            'duration_days' => 3,
            'total_amount' => 300000,
            'status' => 'menunggu_pembayaran_denda',
            'shipping_method' => 'ambil_toko',
            'shipping_address' => 'Ambil di toko',
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'price_per_day' => 100000,
            'subtotal' => 300000,
        ]);

        $unit = EquipmentUnit::create([
            'client_id' => $client->id,
            'product_id' => $this->product->id,
            'unit_code' => sprintf('UNIT-%03d', $this->seq),
            'condition' => 'baik',
            'status' => 'disewa',
        ]);

        OrderItemUnit::create([
            'order_item_id' => $item->id,
            'equipment_unit_id' => $unit->id,
        ]);

        ReturnModel::create([
            'order_id' => $order->id,
            'return_method' => 'ambil_toko',
            'return_date' => now(),
            'return_status' => 'diterima',
            'late_hours' => 5,
            'calculated_late_fee' => 50000,
            'late_fee_amount' => 50000,
            'late_fee_status' => 'menunggu_verifikasi',
            'late_fee_proof' => 'returns/bukti-denda.jpg',
        ]);

        return $order;
    }

    private function attachKtp(Order $order): IdentityGuarantee
    {
        return IdentityGuarantee::create([
            'order_id' => $order->id,
            'customer_id' => $order->user_id,
            'full_name' => 'Pelanggan Telat',
            'identity_number' => '3578010101010001',
            'identity_document_image' => 'identity/ktp.jpg',
            'face_image' => 'identity/face.jpg',
            'identity_address' => 'Jl. Contoh No. 1',
            'status' => 'dititipkan',
            'deposited_at' => now()->subDays(3),
        ]);
    }

    /**
     * Order telat yang belum punya bukti bayar denda (alur terbitkan tagihan).
     */
    private function createOrderWithUnpaidFine(): Order
    {
        $this->seq++;

        $order = Order::create([
            'client_id' => $this->client->id,
            'user_id' => $this->customer->id,
            'order_number' => sprintf('ORD-TAGIH-%03d', $this->seq),
            'rental_start_date' => now()->subDays(3),
            'rental_end_date' => now()->subHours(5),
            'duration_days' => 3,
            'total_amount' => 300000,
            'status' => 'sedang_disewa',
            'shipping_method' => 'ambil_toko',
            'shipping_address' => 'Ambil di toko',
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'price_per_day' => 100000,
            'subtotal' => 300000,
        ]);

        $unit = EquipmentUnit::create([
            'client_id' => $this->client->id,
            'product_id' => $this->product->id,
            'unit_code' => sprintf('TAGIH-%03d', $this->seq),
            'condition' => 'baik',
            'status' => 'disewa',
        ]);

        OrderItemUnit::create([
            'order_item_id' => $item->id,
            'equipment_unit_id' => $unit->id,
        ]);

        return $order;
    }

    public function test_terbitkan_tagihan_denda_melepas_unit_tapi_ktp_tetap_ditahan(): void
    {
        $order = $this->createOrderWithUnpaidFine();
        $ktp = $this->attachKtp($order);
        $unit = EquipmentUnit::where('client_id', $this->client->id)->firstOrFail();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.returns.process', $order), [
                'action_type' => 'denda',
                'late_fee_amount' => 40000,
            ]);

        $response->assertRedirect(route('admin.returns.index'));
        $response->assertSessionHas('success');

        $order->refresh();

        $this->assertSame('menunggu_pembayaran_denda', $order->status);
        $this->assertSame('menunggu_pembayaran', $order->returnModel->late_fee_status);
        $this->assertSame('diterima', $order->returnModel->return_status);

        // Barang fisik sudah kembali ke toko -> unit bisa disewakan lagi.
        $this->assertSame('tersedia', $unit->fresh()->status);

        // KTP tetap ditahan sampai denda lunas.
        $this->assertSame('dititipkan', $ktp->fresh()->status);
    }

    public function test_terbitkan_tagihan_denda_tidak_melepas_unit_yang_rusak(): void
    {
        $order = $this->createOrderWithUnpaidFine();
        $unit = EquipmentUnit::where('client_id', $this->client->id)->firstOrFail();
        $unit->update(['status' => 'rusak', 'condition' => 'rusak']);

        $response = $this->actingAs($this->admin)
            ->post(route('admin.returns.process', $order), [
                'action_type' => 'denda',
                'late_fee_amount' => 40000,
            ]);

        $response->assertRedirect(route('admin.returns.index'));
        $response->assertSessionHas('success');

        $this->assertSame('rusak', $unit->fresh()->status);
    }

    public function test_proses_pengembalian_diblokir_selama_bukti_denda_belum_diverifikasi(): void
    {
        $order = $this->createOrderWithPendingProof();

        $response = $this->actingAs($this->admin)
            ->from(route('admin.returns.index'))
            ->post(route('admin.returns.process', $order), [
                'action_type' => 'normal',
                'late_fee_amount' => 0,
            ]);

        $response->assertRedirect(route('admin.returns.index'));
        $response->assertSessionHas('error');

        $this->assertSame('menunggu_pembayaran_denda', $order->fresh()->status);
        $this->assertDatabaseHas('returns', [
            'order_id' => $order->id,
            'late_fee_status' => 'menunggu_verifikasi',
        ]);
    }

    public function test_admin_menerima_bukti_denda_dan_pengembalian_selesai(): void
    {
        Event::fake([ReturnAccepted::class, FineIssued::class]);

        $order = $this->createOrderWithPendingProof();
        $ktp = $this->attachKtp($order);
        $unit = EquipmentUnit::where('client_id', $this->client->id)->firstOrFail();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.returns.verify-late-fee', $order), [
                'decision' => 'terima',
            ]);

        $response->assertRedirect(route('admin.returns.index'));
        $response->assertSessionHas('success');

        $order->refresh();
        $return = $order->returnModel;

        $this->assertSame('selesai', $order->status);
        $this->assertSame('lunas', $return->late_fee_status);
        $this->assertSame('selesai', $return->return_status);
        $this->assertSame($this->admin->id, $return->late_fee_verified_by);
        $this->assertNotNull($return->late_fee_verified_at);
        $this->assertNull($return->late_fee_rejection_reason);
        $this->assertSame('tersedia', $unit->fresh()->status);
        $this->assertSame('dikembalikan', $ktp->fresh()->status);

        Event::assertDispatched(ReturnAccepted::class);
    }

    public function test_menolak_bukti_denda_wajib_menyertakan_alasan(): void
    {
        $order = $this->createOrderWithPendingProof();

        $response = $this->actingAs($this->admin)
            ->from(route('admin.returns.index'))
            ->post(route('admin.returns.verify-late-fee', $order), [
                'decision' => 'tolak',
            ]);

        $response->assertSessionHasErrors('rejection_reason');

        $this->assertDatabaseHas('returns', [
            'order_id' => $order->id,
            'late_fee_status' => 'menunggu_verifikasi',
        ]);
        $this->assertSame('menunggu_pembayaran_denda', $order->fresh()->status);
    }

    public function test_menolak_bukti_denda_mengembalikan_tagihan_ke_pelanggan(): void
    {
        Event::fake([FineIssued::class]);

        $order = $this->createOrderWithPendingProof();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.returns.verify-late-fee', $order), [
                'decision' => 'tolak',
                'rejection_reason' => 'Nominal transfer tidak sesuai tagihan.',
            ]);

        $response->assertRedirect(route('admin.returns.index'));
        $response->assertSessionHas('success');

        $order->refresh();
        $return = $order->returnModel;

        $this->assertSame('menunggu_pembayaran_denda', $order->status);
        $this->assertSame('ditolak', $return->late_fee_status);
        $this->assertSame('Nominal transfer tidak sesuai tagihan.', $return->late_fee_rejection_reason);
        $this->assertSame($this->admin->id, $return->late_fee_verified_by);
        $this->assertNotNull($return->late_fee_verified_at);

        // Pelanggan boleh mengunggah ulang bukti denda.
        $this->assertTrue($order->fresh()->can_pay_late_fee);

        Event::assertDispatched(FineIssued::class);
    }

    public function test_bukti_yang_sudah_lunas_tidak_bisa_diverifikasi_dua_kali(): void
    {
        $order = $this->createOrderWithPendingProof();

        $this->actingAs($this->admin)->post(route('admin.returns.verify-late-fee', $order), [
            'decision' => 'terima',
        ]);

        $response = $this->actingAs($this->admin)
            ->from(route('admin.returns.index'))
            ->post(route('admin.returns.verify-late-fee', $order), [
                'decision' => 'terima',
            ]);

        $response->assertSessionHas('error');
        $this->assertSame('lunas', $order->fresh()->returnModel->late_fee_status);
    }

    public function test_denda_tunai_tercatat_di_tabel_payments(): void
    {
        $order = $this->createOrderWithUnpaidFine();

        $response = $this->actingAs($this->admin)
            ->post(route('admin.returns.process', $order), [
                'action_type' => 'normal',
                'late_fee_amount' => 50000,
            ]);

        $response->assertRedirect(route('admin.returns.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'payment_type' => 'late_fee',
            'amount' => 50000,
            'status' => 'terverifikasi',
            'payment_proof' => null,
            'client_payment_method_id' => null,
            'verified_by' => $this->admin->id,
        ]);

        $payment = Payment::where('order_id', $order->id)->where('payment_type', 'late_fee')->firstOrFail();
        $this->assertNotNull($payment->paid_at);
        $this->assertNotNull($payment->verified_at);
        $this->assertStringContainsString('tunai', (string) $payment->notes);

        // latestPayment tetap menunjuk pembayaran sewa, bukan denda.
        $this->assertNull($order->fresh()->latestPayment);
    }

    public function test_denda_tunai_tidak_tercatat_dua_kali(): void
    {
        $order = $this->createOrderWithUnpaidFine();

        $this->actingAs($this->admin)->post(route('admin.returns.process', $order), [
            'action_type' => 'normal',
            'late_fee_amount' => 50000,
        ]);

        // Percobaan kedua setelah order selesai tidak boleh menambah baris baru.
        $this->actingAs($this->admin)->post(route('admin.returns.process', $order), [
            'action_type' => 'normal',
            'late_fee_amount' => 50000,
        ]);

        $this->assertSame(
            1,
            Payment::where('order_id', $order->id)->where('payment_type', 'late_fee')->count()
        );
    }

    public function test_bukti_denda_diterima_tercatat_di_tabel_payments(): void
    {
        $order = $this->createOrderWithPendingProof();

        $this->actingAs($this->admin)->post(route('admin.returns.verify-late-fee', $order), [
            'decision' => 'terima',
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'payment_type' => 'late_fee',
            'amount' => 50000,
            'status' => 'terverifikasi',
            'payment_proof' => 'returns/bukti-denda.jpg',
            'verified_by' => $this->admin->id,
        ]);
    }

    public function test_bukti_denda_ditolak_tidak_mencatat_pembayaran(): void
    {
        $order = $this->createOrderWithPendingProof();

        $this->actingAs($this->admin)->post(route('admin.returns.verify-late-fee', $order), [
            'decision' => 'tolak',
            'rejection_reason' => 'Nominal transfer tidak sesuai tagihan.',
        ]);

        $this->assertDatabaseMissing('payments', [
            'order_id' => $order->id,
            'payment_type' => 'late_fee',
        ]);
    }

    public function test_pengembalian_tanpa_denda_tidak_mencatat_pembayaran_denda(): void
    {
        $order = $this->createOrderWithUnpaidFine();

        $this->actingAs($this->admin)->post(route('admin.returns.process', $order), [
            'action_type' => 'normal',
            'late_fee_amount' => 0,
        ]);

        $this->assertDatabaseMissing('payments', [
            'order_id' => $order->id,
            'payment_type' => 'late_fee',
        ]);
    }

    public function test_admin_toko_lain_tidak_bisa_memverifikasi_bukti_denda(): void
    {
        $otherAdmin = User::factory()->create([
            'client_id' => $this->otherClient->id,
            'role' => 'admin_rental',
            'status' => 'aktif',
        ]);

        $order = $this->createOrderWithPendingProof();

        $response = $this->actingAs($otherAdmin)
            ->post(route('admin.returns.verify-late-fee', $order), [
                'decision' => 'terima',
            ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('returns', [
            'order_id' => $order->id,
            'late_fee_status' => 'menunggu_verifikasi',
        ]);
    }
}
