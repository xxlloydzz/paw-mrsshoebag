<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// Kasus khusus: layanan nonaktif, harga belum final, jumlah desimal, verifikasi bayar, jam WIB, dan batas login.
class AturanBookingDanLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function booking(string $service, float $qty = 1, array $addons = []): TestResponse
    {
        return $this->post(route('customer.orders.store'), [
            'customer_name' => 'Tamu Coba', 'email' => 'tamu@example.com', 'whatsapp' => '081234567890',
            'items' => [['service_id' => Service::where('name', $service)->value('id'), 'item_name' => 'Barang', 'qty' => $qty, 'addons' => $addons]],
        ]);
    }

    private function pesananTerbaru(): Order
    {
        return Order::latest('id')->firstOrFail();
    }

    public function test_layanan_atau_kategori_nonaktif_tidak_bisa_dibooking(): void
    {
        $jumlahAwal = Order::count();

        Service::where('name', 'White Shoes')->update(['is_active' => false]);
        $this->booking('White Shoes')->assertSessionHasErrors('items.0.service_id');

        Category::where('slug', 'helm')->update(['is_active' => false]);
        $this->booking('Helm Clean')->assertSessionHasErrors('items.0.service_id');

        $retouch = Service::where('name', 'Re-Touch Shoes')->first();
        $retouch->update(['is_active' => false]);
        $this->booking('Suede', 1, [$retouch->id])->assertSessionHasErrors('items.0.addons.0');

        $this->assertSame($jumlahAwal, Order::count());
    }

    public function test_harga_belum_final_tidak_bisa_dibayar_sampai_admin_mengisi_harga(): void
    {
        // "Dompet" = tanya admin (Rp 0), "Stroller Premium" = harga rentang
        foreach (['Dompet', 'Stroller Premium'] as $service) {
            $response = $this->booking($service);
            $order = $this->pesananTerbaru();

            $response->assertRedirect($order->link('show'));
            $this->assertTrue($order->needs_quote);
            $this->get($order->link('pay'))->assertRedirect($order->link('show'));
            $this->post($order->link('pay-xendit'))->assertForbidden();
            $this->get($order->link('show'))->assertSee('Menunggu harga final dari toko');
        }

        $this->actingAs(User::where('role', 'staf')->first());
        $data = ['status' => 'dikonfirmasi', 'payment_status' => 'belum_bayar', 'admin_note' => Order::QUOTE_NOTE, 'price_final' => 1];

        $this->put(route('admin.orders.update', $order), ['total' => 0] + $data)->assertSessionHasErrors('total');
        $this->assertTrue($order->fresh()->needs_quote);

        $this->put(route('admin.orders.update', $order), ['total' => 350000] + $data)->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertTrue($order->canPay());
        $this->assertNull($order->admin_note); // catatan "masih perkiraan" ikut hilang
    }

    public function test_simpan_tanpa_centang_final_tetap_menahan_pembayaran(): void
    {
        $this->booking('Stroller Premium');
        $order = $this->pesananTerbaru();

        $this->actingAs(User::where('role', 'staf')->first())
            ->put(route('admin.orders.update', $order), ['status' => 'dikonfirmasi', 'payment_status' => 'belum_bayar', 'total' => 300000]);

        $this->assertFalse($order->fresh()->canPay());
    }

    public function test_jumlah_dibulatkan_kecuali_meter_persegi(): void
    {
        $this->booking('White Shoes', 1.5); // 2 x 75.000
        $this->assertSame(150000, $this->pesananTerbaru()->total);

        $this->booking('Carpet Regular', 2.5); // 2,5 m² x 30.000
        $this->assertSame(75000, $this->pesananTerbaru()->total);
    }

    public function test_pesanan_lunas_tidak_bisa_ditolak_dan_tanggal_lunas_terkunci(): void
    {
        $this->actingAs(User::where('role', 'staf')->first());
        $order = Order::paid()->firstOrFail();

        $this->post(route('admin.orders.verify-payment', $order), ['action' => 'tolak'])->assertSessionHas('error');
        $this->assertSame('lunas', $order->fresh()->payment_status);

        $this->put(route('admin.orders.update', $order), ['status' => $order->status, 'payment_status' => 'belum_bayar', 'total' => $order->total]);
        $this->assertEquals($order->paid_at, $order->fresh()->paid_at);
        $this->assertSame('lunas', $order->fresh()->payment_status);
    }

    public function test_ajakan_antar_barang_hanya_sebelum_dikerjakan(): void
    {
        $order = Order::where('status', 'dikonfirmasi')->firstOrFail();
        $this->assertStringContainsString('Silakan antar barang', WhatsAppService::messageForCustomer($order));

        $order->status = 'selesai';
        $this->assertStringNotContainsString('Silakan antar barang', WhatsAppService::messageForCustomer($order));
    }

    public function test_tanggal_pesanan_memakai_jam_wib(): void
    {
        $this->travelTo(Carbon::parse('2026-12-25 06:30', 'Asia/Jakarta'));
        $this->booking('Suede');

        $order = $this->pesananTerbaru();
        $this->assertStringStartsWith('MSB-20261225-', $order->code);
        $this->assertSame('2026-12-25 06:30', $order->created_at->format('Y-m-d H:i'));
    }

    public function test_login_dibatasi_setelah_lima_kali_salah(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), ['email' => 'staf@mrsshoebag.com', 'password' => 'salah']);
        }

        $this->post(route('login'), ['email' => 'staf@mrsshoebag.com', 'password' => 'staf123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('login'), ['email' => 'staf@mrsshoebag.com', 'password' => 'staf123'])->assertRedirect(route('admin.dashboard'));
    }

    public function test_pendaftaran_merapikan_nomor_dan_pesan_error_berbahasa_indonesia(): void
    {
        $data = ['email' => 'baru@example.com', 'phone' => '0812-3456-7890', 'password' => 'rahasia1', 'password_confirmation' => 'rahasia1'];

        $this->post(route('register'), $data)->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
        $this->post(route('register'), ['name' => 'Baru', 'password_confirmation' => 'beda'] + $data)
            ->assertSessionHasErrors(['password' => 'Konfirmasi password tidak sama.']);

        $this->post(route('register'), ['name' => 'Baru'] + $data)->assertRedirect();
        $this->assertSame('6281234567890', User::where('email', 'baru@example.com')->value('phone'));
    }
}
