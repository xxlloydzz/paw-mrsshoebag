<?php

namespace Tests\Feature;

use App\Mail\OrderMail;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\WhatsAppService;
use App\Services\XenditService;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Pengujian regresi & verifikasi perbaikan berdasarkan SECURITY_AUDIT_MRSSHOEBAG.md.
class SecurityAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function validBookingPayload(array $override = []): array
    {
        $kanvas = Service::where('name', 'Sepatu Kanvas')->firstOrFail();

        return array_replace_recursive([
            'customer_name' => 'Pelanggan Uji',
            'email' => 'uji@example.com',
            'whatsapp' => '081234567890',
            'notes' => 'Catatan singkat',
            'items' => [
                ['service_id' => $kanvas->id, 'item_name' => 'Sneakers Uji', 'qty' => 1, 'addons' => []],
            ],
        ], $override);
    }

    // OBS-01: validasi & normalisasi nomor WhatsApp konsisten di semua form
    public function test_obs01_validasi_whatsapp_menolak_input_invalid_dan_menormalisasi_format_valid(): void
    {
        $awal = Order::count();

        foreach (['abc', '---------', '1       1', '000000000', '12345', '081234567890123456789'] as $invalid) {
            $this->post(route('customer.orders.store'), $this->validBookingPayload(['whatsapp' => $invalid]))
                ->assertSessionHasErrors('whatsapp');

            $this->post(route('register'), [
                'name' => 'User Uji',
                'email' => 'u-'.md5($invalid).'@example.com',
                'phone' => $invalid,
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])->assertSessionHasErrors('phone');
        }

        // Request invalid tidak membuat order dan tidak mengirim email
        $this->assertSame($awal, Order::count());
        Mail::assertNothingSent();

        // Format setara menghasilkan nilai canonical sama
        $this->assertSame('6281234567890', WhatsAppService::normalize('0812-3456-7890'));
        $this->assertSame('6281234567890', WhatsAppService::normalize('+62 812 3456 7890'));
        $this->assertSame('6281234567890', WhatsAppService::normalize('6281234567890'));

        // Frontend booking memuat pattern & maxlength pada input WhatsApp
        $this->get(route('customer.orders.create'))
            ->assertOk()
            ->assertSee('name="whatsapp"', false)
            ->assertSee('pattern="[0-9+\-\s\(\)]{9,20}"', false)
            ->assertSee('maxlength="20"', false);
    }

    // OBS-02: kebijakan password minimal 8 karakter, maks 72 karakter, tersimpan sebagai hash
    public function test_obs02_kebijakan_password_minimal_8_dan_maksimal_72_karakter(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('Minimal 8 karakter.')->assertSee('minlength="8"', false);

        // 6 dan 7 karakter ditolak
        foreach (['123456', '1234567'] as $short) {
            $this->post(route('register'), [
                'name' => 'Pendek',
                'email' => "short-{$short}@example.com",
                'phone' => '081234567890',
                'password' => $short,
                'password_confirmation' => $short,
            ])->assertSessionHasErrors('password');
        }

        // > 72 karakter ditolak (mencegah silent truncation bcrypt)
        $tooLong = str_repeat('a', 73);
        $this->post(route('register'), [
            'name' => 'Kepanjangan',
            'email' => 'long@example.com',
            'phone' => '081234567890',
            'password' => $tooLong,
            'password_confirmation' => $tooLong,
        ])->assertSessionHasErrors('password');

        // Passphrase 64 karakter diterima & tersimpan sebagai hash (bukan plaintext)
        $passphrase = str_repeat('kuda-laut-', 6).'2026';
        $this->post(route('register'), [
            'name' => 'Passphrase User',
            'email' => 'passphrase@example.com',
            'phone' => '081234567890',
            'password' => $passphrase,
            'password_confirmation' => $passphrase,
        ])->assertRedirect(route('customer.dashboard'));

        $user = User::where('email', 'passphrase@example.com')->firstOrFail();
        $this->assertNotSame($passphrase, $user->password);
        $this->assertTrue(Hash::check($passphrase, $user->password));

        // Admin juga tidak bisa membuat akun staf dengan password < 8 karakter
        $this->actingAs(User::where('role', 'admin')->firstOrFail())
            ->post(route('admin.users.store'), [
                'name' => 'Staf Pendek',
                'email' => 'stafpendek@mrsshoebag.com',
                'role' => 'staf',
                'password' => '1234567',
                'password_confirmation' => '1234567',
            ])->assertSessionHasErrors('password');
    }

    // OBS-03: batas panjang input frontend & backend menolak input berlebihan secara terkontrol
    public function test_obs03_batas_panjang_input_ditolak_terkontrol(): void
    {
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'customer_name' => str_repeat('A', 101),
            'notes' => str_repeat('N', 501),
        ]))->assertSessionHasErrors(['customer_name', 'notes']);

        $this->get(route('customer.orders.create'))
            ->assertOk()
            ->assertSee('maxlength="100"', false)
            ->assertSee('maxlength="150"', false)
            ->assertSee('maxlength="500"', false);

        // Total pesanan admin tidak boleh overflow int
        $order = Order::firstOrFail();
        $this->actingAs(User::where('role', 'admin')->firstOrFail())
            ->put(route('admin.orders.update', $order), [
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'total' => 2000000000,
            ])->assertSessionHasErrors('total');
    }

    // RISK-02 & RISK-03: IDOR antar customer dan validasi token guest order
    public function test_risk02_dan_risk03_idor_customer_dan_proteksi_token_tamu(): void
    {
        $budi = User::where('email', 'budi@example.com')->firstOrFail();
        $sari = User::where('email', 'sari@example.com')->firstOrFail();

        $orderBudi = Order::where('user_id', $budi->id)->firstOrFail();
        $orderBudi->update(['status' => 'menunggu_konfirmasi', 'payment_status' => 'belum_bayar', 'needs_quote' => false, 'total' => 55000]);

        // Sari tidak boleh membaca, membayar, memulai Xendit, atau membatalkan pesanan Budi
        $this->actingAs($sari);
        $this->get(route('customer.orders.show', $orderBudi))->assertNotFound();
        $this->get(route('customer.orders.pay', $orderBudi))->assertNotFound();
        $this->post(route('customer.orders.pay-xendit', $orderBudi))->assertNotFound();
        $this->patch(route('customer.orders.cancel', $orderBudi))->assertNotFound();

        // Tamu dengan token salah/kosong ditolak (404)
        auth()->logout();
        $this->get(route('customer.orders.show', ['order' => $orderBudi, 't' => 'token-salah']))->assertNotFound();
        $this->get(route('customer.orders.show', ['order' => $orderBudi, 't' => '']))->assertNotFound();

        // Tamu dengan token sah boleh akses, dan header Referrer-Policy + Cache-Control ketat
        $guestRes = $this->get($orderBudi->link('show'))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $cacheControl = (string) $guestRes->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    // RISK-04, RISK-09, RISK-26 & PASS-09..PASS-13: harga server-side, tolak manipulasi & addon lintas kategori
    public function test_risk04_dan_risk26_harga_server_side_dan_penolakan_payload_manipulasi(): void
    {
        $kanvas = Service::where('name', 'Sepatu Kanvas')->firstOrFail();        // 55.000
        $retouch = Service::where('name', 'Re-Touch Shoes')->firstOrFail();      // 65.000
        $twoSide = Service::where('name', 'Springbed Two Side')->firstOrFail();  // addon kategori rumah (bukan sepatu)

        // Express pada barang kecil (Sepatu): (2x(55k + 65k) + 1x55k) * 2 = 590.000
        // Kirim field manipulasi total/price/payment_status/status untuk uji overposting (RISK-09)
        $this->post(route('customer.orders.store'), [
            'customer_name' => 'Pembeli Uji',
            'email' => 'pembeli@example.com',
            'whatsapp' => '081234567890',
            'is_express' => 1,
            'on_site' => 0,
            'total' => 1,
            'payment_status' => 'lunas',
            'status' => 'selesai',
            'user_id' => 1,
            'items' => [
                ['service_id' => $kanvas->id, 'item_name' => 'Sepatu 1', 'qty' => 2, 'addons' => [$retouch->id], 'price' => 1],
                ['service_id' => $kanvas->id, 'item_name' => 'Sepatu 2', 'qty' => 1, 'addons' => []],
            ],
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(590000, $order->total);
        $this->assertSame('minangkabau', $order->branch);
        $this->assertSame('belum_bayar', $order->payment_status);
        $this->assertSame('menunggu_konfirmasi', $order->status);
        $this->assertNull($order->user_id);

        // Home Service (on_site=1) ditolak untuk barang kecil (non-rumah)
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'on_site' => 1, 'visit_address' => 'Jalan Melati 11', 'visit_at' => today()->addDay()->format('Y-m-d H:i'),
        ]))->assertSessionHasErrors('on_site');

        // Home Service (on_site=1) diizinkan untuk kategori furnitur & rumah (Springbed 200k + 100k = 300k)
        $springbed = Service::where('name', 'Springbed Single (One Side)')->firstOrFail();
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'is_express' => 0,
            'on_site' => 1, 'visit_address' => 'Jalan Melati 11', 'visit_at' => today()->addDay()->format('Y-m-d H:i'),
            'branch' => 'ragunan',
            'items' => [['service_id' => $springbed->id, 'item_name' => 'Springbed Utama', 'qty' => 1]],
        ]))->assertRedirect();

        $homeOrder = Order::latest('id')->firstOrFail();
        $this->assertSame(300000, $homeOrder->total);
        $this->assertTrue($homeOrder->on_site);
        $this->assertSame('ragunan', $homeOrder->branch);
        $this->get($homeOrder->link('show'))->assertOk()->assertSee('Mrs. Shoe & Bag Ragunan');

        // Cabang tidak valid ditolak
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'branch' => 'cabang-palsu',
        ]))->assertSessionHasErrors('branch');

        // Halaman Home & Booking memakai Minangkabau sebagai alamat default
        $this->get('/')->assertOk()
            ->assertSee('Mrs. Shoe & Bag Minangkabau')
            ->assertSee('https://maps.app.goo.gl/zcoTuRdyKQGUZ7zB6');
        $this->get(route('customer.orders.create'))->assertOk()
            ->assertSee('Reguler')
            ->assertSee('Express')
            ->assertSee('Mrs. Shoe & Bag Minangkabau')
            ->assertSee('Mrs. Shoe & Bag Cinere Raya');

        // Addon dari kategori berbeda ditolak
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'items' => [['service_id' => $kanvas->id, 'item_name' => 'Sepatu', 'qty' => 1, 'addons' => [$twoSide->id]]],
        ]))->assertSessionHasErrors('items.0.addons');

        // Addon duplikat ditolak
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'items' => [['service_id' => $kanvas->id, 'item_name' => 'Sepatu', 'qty' => 1, 'addons' => [$retouch->id, $retouch->id]]],
        ]))->assertSessionHasErrors('items.0.addons.0');

        // Qty di luar batas (0, negatif, 501) ditolak
        foreach ([0, -2, 501] as $badQty) {
            $this->post(route('customer.orders.store'), $this->validBookingPayload([
                'items' => [['service_id' => $kanvas->id, 'item_name' => 'Sepatu', 'qty' => $badQty]],
            ]))->assertSessionHasErrors('items.0.qty');
        }
    }

    // RISK-05 & RISK-06: form upload bukti dihapus, diganti Xendit dengan verifikasi webhook, nominal, dan idempotency
    public function test_risk05_dan_risk06_keamanan_payment_gateway_xendit_dan_webhook(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_audit_key',
            'services.xendit.webhook_token' => 'audit_webhook_secret_token',
            'services.xendit.base_url' => 'https://api.xendit.co',
        ]);

        $order = Order::where('payment_status', 'belum_bayar')->where('status', '!=', 'dibatalkan')->firstOrFail();

        // Halaman bayar tidak lagi memuat form upload bukti bayar
        $this->get($order->link('pay'))
            ->assertOk()
            ->assertSee('Bayar sekarang via Xendit')
            ->assertDontSee('Upload bukti bayar');

        // Endpoint upload lama sudah tidak menerima POST
        $this->post($order->link('pay'))->assertStatus(405);

        // Webhook tanpa token atau token salah wajib ditolak 401
        $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_fake_1',
            'external_id' => $order->code,
            'status' => 'PAID',
            'paid_amount' => $order->total,
        ])->assertStatus(401);

        $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_fake_1',
            'external_id' => $order->code,
            'status' => 'PAID',
            'paid_amount' => $order->total,
        ], ['x-callback-token' => 'token-salah'])->assertStatus(401);

        $this->assertSame('belum_bayar', $order->fresh()->payment_status);

        // Payload "Test and Save" Xendit (token sah, order tidak ditemukan) balas 200 tanpa mengubah DB
        $this->postJson(route('webhooks.xendit'), [
            'id' => '5e0cb0bbf4d38b20d5421b72',
            'external_id' => 'invoice_test_dashboard',
            'status' => 'PAID',
            'amount' => 10000,
        ], ['x-callback-token' => 'audit_webhook_secret_token'])->assertOk()->assertJson(['status' => 'ignored']);

        // Webhook dengan nominal tidak cocok ditolak 422 dan pesanan tetap belum_bayar
        $this->postJson(route('webhooks.xendit'), [
            'id' => 'inv_mismatch',
            'external_id' => $order->code,
            'status' => 'PAID',
            'amount' => 1000,
            'paid_amount' => 1000,
        ], ['x-callback-token' => 'audit_webhook_secret_token'])->assertStatus(422);

        $this->assertSame('belum_bayar', $order->fresh()->payment_status);

        // Parameter URL ?payment=success tidak boleh menandai lunas jika API Xendit masih PENDING
        $order->update(['xendit_invoice_id' => 'inv_pending_1']);
        Http::fake([
            'https://api.xendit.co/v2/invoices/inv_pending_1' => Http::response([
                'id' => 'inv_pending_1',
                'status' => 'PENDING',
                'amount' => $order->total,
            ], 200),
        ]);
        $this->get($order->link('show').'&payment=success')->assertOk();
        $this->assertSame('belum_bayar', $order->fresh()->payment_status);

        // Webhook valid dengan nominal cocok mengubah status ke lunas secara atomik & idempotent
        $validPayload = [
            'id' => 'inv_pending_1',
            'external_id' => $order->code,
            'status' => 'PAID',
            'amount' => $order->total,
            'paid_amount' => $order->total,
            'payment_channel' => 'BCA',
        ];
        $this->postJson(route('webhooks.xendit'), $validPayload, ['x-callback-token' => 'audit_webhook_secret_token'])
            ->assertOk()->assertJson(['status' => 'paid']);

        $order->refresh();
        $this->assertSame('lunas', $order->payment_status);
        $this->assertSame('BCA', $order->xendit_payment_channel);
        Mail::assertSentCount(1);

        // Replay webhook duplikat tidak boleh mengirim email dua kali
        $this->postJson(route('webhooks.xendit'), $validPayload, ['x-callback-token' => 'audit_webhook_secret_token'])
            ->assertOk()->assertJson(['status' => 'already_paid']);
        Mail::assertSentCount(1);

        // Customer tidak bisa memverifikasi pembayarannya sendiri di endpoint admin
        $this->actingAs(User::where('email', 'budi@example.com')->firstOrFail())
            ->post(route('admin.orders.verify-payment', $order), ['action' => 'lunas_kasir'])
            ->assertForbidden();
    }

    // RISK-07, RISK-08 & PASS-08: escaping HTML inert di customer, admin, email, PDF, dan proteksi CSV injection
    public function test_risk07_dan_risk08_escaping_xss_dan_sanitasi_csv_serta_sqli_literal(): void
    {
        $inert = '<b>AUDIT-HTML</b>';
        $this->post(route('customer.orders.store'), $this->validBookingPayload([
            'customer_name' => "=CMD|{$inert}",
            'notes' => "Catatan {$inert} ' OR '1'='1",
            'items' => [['service_id' => Service::where('name', 'Sepatu Kanvas')->value('id'), 'item_name' => "Sepatu {$inert}", 'qty' => 1]],
        ]))->assertRedirect();

        $order = Order::latest('id')->firstOrFail();

        // Customer view: HTML ter-escape
        $this->get($order->link('show'))
            ->assertOk()
            ->assertSee('&lt;b&gt;AUDIT-HTML&lt;/b&gt;', false)
            ->assertDontSee('<b>AUDIT-HTML</b>', false);

        // Email HTML: HTML ter-escape
        Mail::assertSent(OrderMail::class, function (OrderMail $mail) {
            $html = $mail->render();

            return str_contains($html, '&lt;b&gt;AUDIT-HTML&lt;/b&gt;') && ! str_contains($html, '<b>AUDIT-HTML</b>');
        });

        // Admin view + pencarian dengan karakter kutip SQLi-like aman
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $this->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('&lt;b&gt;AUDIT-HTML&lt;/b&gt;', false)
            ->assertDontSee('<b>AUDIT-HTML</b>', false);

        $this->get(route('admin.orders.index', ['q' => "' OR '1'='1"]))->assertOk();

        // CSV export menetralkan formula awalan "="
        $csv = $this->get(route('admin.reports.csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=CMD|", $csv);
    }

    // RISK-11 & RISK-15: rate limiting pada registrasi & booking publik
    public function test_risk11_dan_risk15_rate_limiting_registrasi_dan_booking(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('register'), ['name' => '', 'email' => '', 'phone' => '', 'password' => '']);
        }
        $this->post(route('register'), ['name' => 'Spam', 'email' => 'spam@example.com', 'phone' => '081234567890', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])
            ->assertStatus(429);

        for ($i = 0; $i < 15; $i++) {
            $this->post(route('customer.orders.store'), []);
        }
        $this->post(route('customer.orders.store'), $this->validBookingPayload())
            ->assertStatus(429);
    }

    // RISK-13: regenerasi sesi saat login dan ubah password
    public function test_risk13_regenerasi_sesi_login_dan_ubah_password(): void
    {
        $this->get(route('login'))->assertOk();
        $beforeLogin = session()->getId();

        $this->post(route('login'), ['email' => 'budi@example.com', 'password' => 'password'])
            ->assertRedirect(route('customer.dashboard'));
        $afterLogin = session()->getId();
        $this->assertNotSame($beforeLogin, $afterLogin);

        // Ubah nama/HP saja tetap bisa tanpa isi password lama
        $this->put(route('customer.profile.update'), [
            'name' => 'Budi Santoso Baru',
            'email' => 'budi@example.com',
            'phone' => '081111111111',
        ])->assertSessionHasNoErrors()->assertRedirect();

        // Ubah password atau email tanpa password lama / password salah ditolak
        $this->put(route('customer.profile.update'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081111111111',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertSessionHasErrors('current_password');

        $this->put(route('customer.profile.update'), [
            'name' => 'Budi Santoso',
            'email' => 'ganti@example.com',
            'phone' => '081111111111',
            'current_password' => 'password-salah',
        ])->assertSessionHasErrors('current_password');

        // Ubah password dengan current_password benar berhasil dan meregenerasi session ID
        $this->put(route('customer.profile.update'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081111111111',
            'current_password' => 'password',
            'password' => 'passwordbaru123',
            'password_confirmation' => 'passwordbaru123',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNotSame($afterLogin, session()->getId());
    }

    // RISK-19 & RISK-21: parameter kategori invalid aman & security headers aktif
    public function test_risk19_dan_risk21_security_headers_dan_kategori_invalid(): void
    {
        $response = $this->get('/');
        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->assertStringContainsString("frame-ancestors 'none'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertFalse($response->headers->has('X-Powered-By'));

        // Parameter kategori tidak dikenal tidak menimbulkan error 500
        $this->get(route('customer.orders.create', ['kategori' => '../../etc/passwd']))->assertOk();

        // Header HSTS aktif saat diakses melalui HTTPS
        $this->get('https://localhost/')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    // Hardening lanjutan: anti-overwrite status Lunas, proteksi host redirect Xendit, & cooldown anti-spam sync
    public function test_hardening_stale_form_admin_redirect_xendit_dan_cooldown_sync(): void
    {
        // 1. Form staf basi (expected_payment_status=belum_bayar) tidak boleh menimpa status Lunas yang baru masuk
        $order = Order::where('payment_status', 'belum_bayar')->where('status', '!=', 'dibatalkan')->firstOrFail();
        $order->update(['branch' => User::where('role', 'staf')->first()->branch]);
        $paidAt = now()->subMinute();
        $order->update([
            'payment_status' => 'lunas',
            'payment_method' => 'xendit',
            'xendit_payment_channel' => 'QRIS',
            'paid_at' => $paidAt,
        ]);

        $this->actingAs(User::where('role', 'staf')->firstOrFail())
            ->put(route('admin.orders.update', $order), [
                'status' => 'dikonfirmasi',
                'payment_status' => 'belum_bayar',
                'expected_payment_status' => 'belum_bayar',
                'total' => $order->total,
            ])->assertRedirect();

        $order->refresh();
        $this->assertSame('dikonfirmasi', $order->status);
        $this->assertSame('lunas', $order->payment_status);
        $this->assertNotNull($order->paid_at);

        // 2. Validasi domain redirect resmi Xendit (cegah open redirect ke domain asing)
        $this->assertTrue(XenditService::isAllowedRedirectUrl('https://checkout-staging.xendit.co/web/abc'));
        $this->assertTrue(XenditService::isAllowedRedirectUrl('https://checkout.xendit.co/web/abc'));
        $this->assertFalse(XenditService::isAllowedRedirectUrl('http://checkout.xendit.co/web/abc'));
        $this->assertFalse(XenditService::isAllowedRedirectUrl('https://xendit.co.evil.com/web/abc'));
        $this->assertFalse(XenditService::isAllowedRedirectUrl('https://evil.com/phish'));

        auth()->logout();
        config([
            'services.xendit.secret_key' => 'xnd_development_guard_key',
            'services.xendit.base_url' => 'https://api.xendit.co',
        ]);

        $unpaid = Order::where('payment_status', 'belum_bayar')->where('status', 'menunggu_konfirmasi')->firstOrFail();
        $unpaid->update(['status' => 'dikonfirmasi']);
        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_evil_url',
                'invoice_url' => 'https://evil.example/fake-checkout',
            ], 200),
            'https://api.xendit.co/v2/invoices/inv_cooldown_test' => Http::response([
                'id' => 'inv_cooldown_test',
                'status' => 'PENDING',
                'amount' => $unpaid->total,
            ], 200),
        ]);

        $this->post($unpaid->link('pay-xendit'))
            ->assertRedirect($unpaid->link('pay'))
            ->assertSessionHas('error');

        // 3. Refresh halaman pesanan berulang tidak membanjiri API Xendit berkat cooldown 15 detik
        $unpaid->update(['xendit_invoice_id' => 'inv_cooldown_test']);
        $this->get($unpaid->link('show'))->assertOk();
        $this->get($unpaid->link('show'))->assertOk();
        $this->get($unpaid->link('show'))->assertOk();

        Http::assertSentCount(2); // 1x POST create (ditolak URL asing) + hanya 1x GET sync (bukan 3x)
    }

    // RISK-14: verifikasi middleware CSRF aktif pada seluruh route mutasi dan tidak ada GET yang mengubah state
    public function test_risk14_csrf_aktif_pada_semua_route_mutasi_dan_tanpa_get_mutasi(): void
    {
        $webGroup = app(Kernel::class)->getMiddlewareGroups()['web'] ?? [];
        $this->assertContains(PreventRequestForgery::class, $webGroup);

        $mutatingActions = ['store', 'update', 'destroy', 'confirm', 'verifyPayment', 'cancel', 'adjust', 'payWithXendit', 'logout'];

        foreach (app('router')->getRoutes() as $route) {
            $methods = $route->methods();
            $action = $route->getActionMethod();

            if (array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $methods)) {
                if ($route->getName() === 'storage.local.upload') {
                    continue; // route internal Laravel yang diproteksi signed URL
                }
                $this->assertContains('web', $route->gatherMiddleware(), 'Route mutasi tanpa middleware web/CSRF: '.$route->uri());
            }

            if (in_array('GET', $methods, true)) {
                $this->assertNotContains($action, $mutatingActions, 'Route GET tidak boleh memanggil aksi mutasi: '.$route->uri());
            }
        }
    }
}
