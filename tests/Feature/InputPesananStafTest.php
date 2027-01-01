<?php

namespace Tests\Feature;

use App\Mail\OrderMail;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Staf menginput transaksi harian: customer yang datang ke toko atau pesan lewat WhatsApp.
class InputPesananStafTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->staf = User::where('role', 'staf')->first();
        $this->actingAs($this->staf);
    }

    private function data(string $service, array $ubah = []): array
    {
        return $ubah + [
            'customer_name' => 'Ibu Rina', 'whatsapp' => '081234567890', 'payment_status' => 'belum_bayar',
            'items' => [['service_id' => Service::where('name', $service)->value('id'), 'item_name' => 'Barang', 'qty' => 1]],
        ];
    }

    public function test_staf_dan_admin_bisa_membuka_form_input_pesanan(): void
    {
        $this->get(route('admin.orders.create'))->assertOk()->assertSee('Simpan pesanan');
        $this->actingAs(User::where('role', 'admin')->first())->get(route('admin.orders.create'))->assertOk();
    }

    public function test_customer_dan_tamu_tidak_bisa_memakai_form_staf(): void
    {
        $jumlahAwal = Order::withoutGlobalScope('cabang')->count();

        $this->actingAs(User::where('role', 'customer')->first());
        $this->get(route('admin.orders.create'))->assertForbidden();
        $this->post(route('admin.orders.store'), $this->data('Suede'))->assertForbidden();

        auth()->logout();
        $this->post(route('admin.orders.store'), $this->data('Suede'))->assertRedirect(route('login'));
        $this->assertSame($jumlahAwal, Order::withoutGlobalScope('cabang')->count());
    }

    public function test_staf_menginput_pesanan_tanpa_email_dan_total_dihitung_otomatis(): void
    {
        $retouch = Service::where('name', 'Re-Touch Shoes')->first();
        $data = $this->data('White Shoes', ['is_express' => 1, 'items_received' => 1, 'payment_status' => 'lunas', 'notify' => 1]);
        $data['items'][0] = ['qty' => 2, 'addons' => [$retouch->id]] + $data['items'][0];

        $response = $this->post(route('admin.orders.store'), $data);
        $order = Order::latest('id')->first();

        $response->assertRedirect(route('admin.orders.show', $order))->assertSessionHas('wa_link');
        $this->assertSame(560000, $order->total); // (75.000 + 65.000) x 2, express 2x
        $this->assertSame('dikonfirmasi', $order->status);
        $this->assertSame('lunas', $order->payment_status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame($this->staf->id, $order->created_by);
        $this->assertNull($order->user_id);
        $this->assertNull($order->email);
        Mail::assertNothingSent();

        // Barang sudah di toko, jadi customer tidak diminta mengantar lagi
        $this->assertStringNotContainsString('Silakan antar barang', WhatsAppService::messageForCustomer($order));
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('diinput '.$this->staf->name);
    }

    public function test_konfirmasi_email_terkirim_kalau_email_diisi(): void
    {
        $this->post(route('admin.orders.store'), $this->data('Suede', ['email' => 'rina@example.com', 'notify' => 1]));

        Mail::assertSent(OrderMail::class, fn ($mail) => $mail->hasTo('rina@example.com'));
    }

    public function test_harga_final_untuk_layanan_rentang(): void
    {
        $jumlahAwal = Order::withoutGlobalScope('cabang')->count();

        // Lunas tanpa harga final ditolak, dan pesanannya tidak tersimpan setengah jalan
        $this->post(route('admin.orders.store'), $this->data('Stroller Premium', ['payment_status' => 'lunas']))->assertSessionHasErrors('total_final');
        $this->assertSame($jumlahAwal, Order::withoutGlobalScope('cabang')->count());

        $this->post(route('admin.orders.store'), $this->data('Stroller Premium', ['payment_status' => 'lunas', 'total_final' => 420000]))->assertSessionHasNoErrors();
        $order = Order::latest('id')->first();
        $this->assertSame(420000, $order->total);
        $this->assertFalse($order->needs_quote);

        // Layanan berharga tetap: harga final dari form diabaikan
        $this->post(route('admin.orders.store'), $this->data('Suede', ['total_final' => 1000]));
        $this->assertSame(85000, Order::latest('id')->first()->total);
    }

    public function test_validasi_form_staf(): void
    {
        $this->post(route('admin.orders.store'), ['items' => []])
            ->assertSessionHasErrors(['customer_name', 'whatsapp', 'payment_status', 'items']);
        $this->post(route('admin.orders.store'), $this->data('Suede', ['whatsapp' => 'abc', 'email' => 'bukan-email']))
            ->assertSessionHasErrors(['whatsapp', 'email']);
    }
}
