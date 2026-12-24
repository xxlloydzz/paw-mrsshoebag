<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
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

    public function test_bukti_bayar_maksimal_10_mb(): void
    {
        Storage::fake('public');
        $order = Order::where('payment_status', 'belum_bayar')->where('status', '!=', 'dibatalkan')->firstOrFail();
        $gambar = fn (int $kb) => UploadedFile::fake()->image('bukti.png')->size($kb);

        $this->post($order->link('upload-proof'), ['payment_proof' => $gambar(10 * 1024 + 1)])
            ->assertSessionHasErrors(['payment_proof' => 'Ukuran gambar maksimal 10 MB.']);
        $this->assertSame('belum_bayar', $order->fresh()->payment_status);

        $this->post($order->link('upload-proof'), ['payment_proof' => $gambar(10 * 1024)])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('menunggu_verifikasi', $order->payment_status);
        Storage::disk('public')->assertExists($order->payment_proof);
    }

    // PHP harus menerima file yang lebih besar dari batas aplikasi, supaya pesan errornya dari aplikasi.
    public function test_batas_php_lebih_besar_dari_batas_aplikasi(): void
    {
        $this->assertContains('PHP_INI_SCAN_DIR', ServeCommand::$passthroughVariables);

        // Jalankan PHP dengan pengaturan yang sama seperti "php artisan serve", lalu tanya batasnya.
        $hasil = Process::env(['PHP_INI_SCAN_DIR' => $_ENV['PHP_INI_SCAN_DIR']])
            ->run([PHP_BINARY, '-r', 'echo (int) ini_get("upload_max_filesize"), " ", (int) ini_get("post_max_size");'])->output();
        [$upload, $post] = explode(' ', $hasil);

        $this->assertGreaterThan(config('laundry.proof_max_mb'), (int) $upload);
        $this->assertGreaterThan((int) $upload, (int) $post);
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
