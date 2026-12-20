<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Alur transaksi inti (booking -> konfirmasi -> verifikasi bayar), perhitungan otomatis, dan laporan.
class BookingDanLaporanTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_tamu_bisa_booking_dan_total_dihitung_otomatis(): void
    {
        Mail::fake();
        $white = Service::where('name', 'White Shoes')->first();      // 75.000
        $retouch = Service::where('name', 'Re-Touch Shoes')->first(); // 65.000 (tambahan)

        $response = $this->post(route('customer.orders.store'), [
            'customer_name' => 'Tamu Coba', 'email' => 'tamu@example.com', 'whatsapp' => '081234567890',
            'is_express' => 1,
            'items' => [['service_id' => $white->id, 'item_name' => 'Sneakers putih', 'qty' => 2, 'addons' => [$retouch->id]]],
        ]);

        $order = Order::latest('id')->first();
        $response->assertRedirect($order->link('pay'));
        // (75.000 + 65.000) x 2 pasang = 280.000, express 2x = 560.000
        $this->assertSame(560000, $order->total);
        $this->assertNull($order->user_id);
        $this->assertSame('628123456789' . '0', $order->whatsapp);
    }

    public function test_booking_tanpa_whatsapp_ditolak(): void
    {
        $this->post(route('customer.orders.store'), ['customer_name' => 'X', 'email' => 'x@example.com', 'items' => []])
            ->assertSessionHasErrors(['whatsapp', 'items']);
    }

    public function test_pesanan_tamu_tidak_bisa_dibuka_tanpa_token(): void
    {
        $order = Order::whereNull('user_id')->first();

        $this->get(route('customer.orders.show', $order))->assertNotFound();
        $this->get($order->link('show'))->assertOk();
    }

    public function test_staf_mengonfirmasi_dan_memverifikasi_pembayaran(): void
    {
        Mail::fake();
        $this->actingAs(User::where('role', 'staf')->first());
        $order = Order::where('status', 'menunggu_konfirmasi')->firstOrFail();
        $order->update(['payment_status' => 'menunggu_verifikasi']); // customer sudah upload bukti bayar

        $this->post(route('admin.orders.confirm', $order))->assertRedirect();
        $this->post(route('admin.orders.verify-payment', $order), ['action' => 'terima'])->assertRedirect();

        $order->refresh();
        $this->assertSame('dikonfirmasi', $order->status);
        $this->assertSame('lunas', $order->payment_status);
        $this->assertNotNull($order->paid_at);
    }

    public function test_daftar_pesanan_bisa_dicari_disaring_dan_diurutkan(): void
    {
        $this->actingAs(User::where('role', 'staf')->first());
        $order = Order::first();

        $this->get(route('admin.orders.index', ['q' => $order->code]))->assertOk()->assertSee($order->code);
        $this->get(route('admin.orders.index', ['status' => 'selesai', 'urut' => 'total_tertinggi']))->assertOk();
    }

    public function test_laporan_dan_export_csv_pdf(): void
    {
        $this->actingAs(User::where('role', 'admin')->first());
        $range = ['dari' => now()->subDays(30)->format('Y-m-d'), 'sampai' => now()->format('Y-m-d')];

        $revenue = Order::paid()->sum('total');
        $this->get(route('admin.reports.index', $range))->assertOk()
            ->assertSee(number_format($revenue, 0, ',', '.'));

        $csv = $this->get(route('admin.reports.csv', $range));
        $csv->assertOk()->assertDownload();
        $this->assertStringContainsString('Kode;Tanggal;Customer', $csv->streamedContent());

        $this->get(route('admin.reports.pdf', $range))->assertOk();

        // Validasi: tanggal "sampai" sebelum "dari"
        $this->get(route('admin.reports.index', ['dari' => '2026-12-10', 'sampai' => '2026-12-01']))
            ->assertSessionHasErrors('sampai');
    }
}
