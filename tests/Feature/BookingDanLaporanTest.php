<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Process;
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
        $response->assertRedirect($order->link('show'));
        $this->assertFalse($order->canPay());
        // (75.000 + 65.000) x 2 pasang = 280.000, express 2x = 560.000
        $this->assertSame(560000, $order->total);
        $this->assertNull($order->user_id);
        $this->assertSame('628123456789'.'0', $order->whatsapp);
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

    public function test_pembayaran_xendit_membuat_invoice_dan_webhook_menandai_lunas(): void
    {
        Mail::fake();
        config([
            'services.xendit.secret_key' => 'xnd_development_test_key',
            'services.xendit.webhook_token' => 'webhook_secret_token_test',
            'services.xendit.base_url' => 'https://api.xendit.co',
        ]);

        $order = Order::where('payment_status', 'belum_bayar')->where('status', '!=', 'dibatalkan')->firstOrFail();

        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_xendit_001',
                'external_id' => $order->code,
                'status' => 'PENDING',
                'amount' => $order->total,
                'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_xendit_001',
            ], 200),
        ]);

        $this->post($order->link('pay-xendit'))
            ->assertRedirect('https://checkout-staging.xendit.co/web/inv_xendit_001');

        $order->refresh();
        $this->assertSame('inv_xendit_001', $order->xendit_invoice_id);
        $this->assertSame('belum_bayar', $order->payment_status);

        // Webhook PAID dari Xendit (timestamp UTC berakhiran Z) otomatis dikonversi ke WIB (UTC+7).
        $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_xendit_001',
            'external_id' => $order->code,
            'status' => 'PAID',
            'amount' => $order->total,
            'paid_amount' => $order->total,
            'payment_channel' => 'QRIS',
            'paid_at' => '2026-12-29T13:09:00.000Z',
        ], ['x-callback-token' => 'webhook_secret_token_test'])->assertOk()->assertJson(['status' => 'paid']);

        $order->refresh();
        $this->assertSame('lunas', $order->payment_status);
        $this->assertSame('xendit', $order->payment_method);
        $this->assertSame('QRIS', $order->xendit_payment_channel);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('2026-12-29 20:09', $order->paid_at->format('Y-m-d H:i'));
    }

    public function test_sinkronisasi_xendit_saat_redirect_kembali_dan_regenerasi_saat_nominal_berubah(): void
    {
        Mail::fake();
        config([
            'services.xendit.secret_key' => 'xnd_development_sync_key',
            'services.xendit.base_url' => 'https://api.xendit.co',
        ]);

        $order = Order::where('payment_status', 'belum_bayar')->where('status', '!=', 'dibatalkan')->firstOrFail();

        // Buat invoice pertama lalu ubah nominal di admin -> invoice baru wajib dibuat dengan nominal terbaru
        $order->update([
            'xendit_invoice_id' => 'inv_old_amount',
            'xendit_external_id' => $order->code,
            'xendit_invoice_url' => 'https://checkout-staging.xendit.co/web/inv_old_amount',
            'xendit_invoice_amount' => $order->total - 10000,
        ]);

        Http::fake([
            'https://api.xendit.co/invoices/inv_old_amount/expire!' => Http::response(['status' => 'EXPIRED']),
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_new_amount',
                'external_id' => $order->code.'-new',
                'status' => 'PENDING',
                'amount' => $order->total,
                'invoice_url' => 'https://checkout-staging.xendit.co/web/inv_new_amount',
            ], 200),
            'https://api.xendit.co/v2/invoices/inv_new_amount' => Http::response([
                'id' => 'inv_new_amount',
                'external_id' => $order->code.'-new',
                'status' => 'PAID',
                'amount' => $order->total,
                'paid_amount' => $order->total,
                'payment_channel' => 'QRIS',
                'paid_at' => now()->toIso8601String(),
            ], 200),
        ]);

        $this->post($order->link('pay-xendit'))
            ->assertRedirect('https://checkout-staging.xendit.co/web/inv_new_amount');

        $this->assertSame('inv_new_amount', $order->fresh()->xendit_invoice_id);

        // Redirect balik dari Xendit langsung sinkronisasi server-to-server -> Lunas
        $this->get($order->link('show').'&payment=success')
            ->assertOk()
            ->assertSee('Pembayaran berhasil diterima!')
            ->assertSee('Xendit (QRIS)');

        $this->assertSame('lunas', $order->fresh()->payment_status);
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

    public function test_staf_mengonfirmasi_dan_menandai_lunas_pembayaran(): void
    {
        Mail::fake();
        $order = Order::where('status', 'menunggu_konfirmasi')->firstOrFail();
        $staff = User::where('role', 'staf')->first();
        $staff->update(['branch' => $order->branch]);
        $this->actingAs($staff);
        $order->update(['payment_status' => 'belum_bayar']);

        $this->post(route('admin.orders.confirm', $order))->assertRedirect();
        $this->post(route('admin.orders.verify-payment', $order), ['action' => 'lunas_kasir'])->assertRedirect();

        $order->refresh();
        $this->assertSame('dikonfirmasi', $order->status);
        $this->assertSame('lunas', $order->payment_status);
        $this->assertSame('kasir', $order->payment_method);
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

    public function test_data_contoh_seeder_cocok_antara_barang_dan_treatment_serta_tolak_addon_springbed_pada_gordyn(): void
    {
        $items = OrderItem::all();
        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $validNames = DatabaseSeeder::sampleItemsForService($item->service_name);
            $this->assertContains($item->item_name, $validNames, "Barang '{$item->item_name}' tidak cocok dengan treatment '{$item->service_name}'.");

            foreach (($item->addons ?? []) as $addon) {
                if (str_starts_with((string) ($addon['name'] ?? ''), 'Springbed')) {
                    $this->assertStringStartsWith('Springbed', $item->service_name);
                }
            }
        }

        // Booking Gordyn dengan addon Springbed Two Side harus ditolak server
        $gordyn = Service::where('name', 'Gordyn')->firstOrFail();
        $twoSide = Service::where('name', 'Springbed Two Side')->firstOrFail();

        $this->post(route('customer.orders.store'), [
            'customer_name' => 'Tamu Gordyn',
            'email' => 'gordyn@example.com',
            'whatsapp' => '081234567890',
            'items' => [['service_id' => $gordyn->id, 'item_name' => 'Gordyn tamu', 'qty' => 2, 'addons' => [$twoSide->id]]],
        ])->assertSessionHasErrors('items.0.addons');
    }
}
