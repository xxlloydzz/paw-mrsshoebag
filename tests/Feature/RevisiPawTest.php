<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\StockService;
use App\Services\XenditService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class RevisiPawTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        config(['laundry.fonnte_token' => null]);
    }

    private function order(string $status = 'menunggu_konfirmasi'): Order
    {
        $order = Order::firstOrFail();
        $order->update(['status' => $status, 'payment_status' => 'belum_bayar', 'paid_at' => null, 'needs_quote' => false,
            'total' => 150000, 'branch' => 'minangkabau', 'items_received' => false, 'xendit_payment_channel' => null]);

        return $order;
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    public function test_konfirmasi_kasir_dan_invoice_pdf(): void
    {
        $o = $this->order();
        $this->get($o->link('invoice'))->assertNotFound();
        $this->post($o->link('pay-xendit'))->assertForbidden();
        $this->actingAs($this->admin());
        $this->post(route('admin.orders.verify-payment', $o), ['action' => 'lunas_kasir'])->assertSessionHas('error');
        $this->post(route('admin.orders.confirm', $o))->assertRedirect();
        $this->assertTrue($o->fresh()->canPay());
        $this->post(route('admin.orders.verify-payment', $o), ['action' => 'lunas_kasir'])->assertRedirect();
        $this->assertSame('kasir', $o->fresh()->payment_method);
        auth()->logout();
        $this->get(route('customer.orders.invoice', $o))->assertNotFound();
        $this->get($o->link())->assertSee('Unduh invoice PDF');
        $pdf = $this->get($o->link('invoice'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
    }

    public function test_mundur_lompat_dan_pembayaran_palsu_ditolak(): void
    {
        $o = $this->order();
        $this->actingAs($this->admin());
        $url = route('admin.orders.update', $o);
        foreach (['menunggu_konfirmasi' => 'diproses', 'dikonfirmasi' => 'selesai', 'siap_diambil' => 'selesai', 'selesai' => 'diproses', 'dibatalkan' => 'dikonfirmasi'] as $from => $to) {
            $o->update(['status' => $from]);
            $this->put($url, ['status' => $to, 'payment_status' => 'belum_bayar', 'total' => $o->total])->assertSessionHasErrors('status');
            $this->assertSame($from, $o->fresh()->status);
        }
        $o->update(['status' => 'siap_diambil']);
        $this->put($url, ['status' => 'siap_diambil', 'payment_status' => 'lunas', 'total' => $o->total])->assertSessionHasErrors('payment_status');
        $o->update(['payment_status' => 'lunas', 'paid_at' => now()]);
        $this->put($url, ['status' => 'selesai', 'payment_status' => 'lunas', 'total' => 1])->assertSessionHasErrors('total');
        $this->put($url, ['status' => 'selesai', 'payment_status' => 'lunas', 'total' => $o->total])->assertSessionHasNoErrors();
        $this->assertSame('selesai', $o->fresh()->status);
        $this->get(route('admin.orders.show', $o))->assertOk()->assertDontSee('Simpan perubahan');
    }

    public function test_batal_invoice_dan_pembayaran_terlambat_hanya_satu_refund(): void
    {
        $o = $this->order('dikonfirmasi');
        $o->update(['xendit_invoice_id' => 'inv-test', 'xendit_invoice_url' => 'https://checkout.xendit.co/test']);
        config(['services.xendit.secret_key' => 'mock']);
        Http::fake(['*/expire!' => Http::response(['status' => 'EXPIRED']), '*/refunds' => Http::response([
            'id' => 'rfd-test', 'status' => 'SUCCEEDED', 'reference_id' => 'refund-'.$o->code.'-1', 'amount' => 150000,
        ])]);
        $this->patch($o->link('cancel'))->assertRedirect();
        $this->assertSame('dibatalkan', $o->fresh()->status);
        $this->assertNull($o->fresh()->xendit_invoice_url);
        for ($i = 0; $i < 2; $i++) {
            XenditService::markPaidFromPayload($o, ['status' => 'PAID', 'id' => 'inv-test', 'amount' => 150000, 'payment_request_id' => 'pr-test']);
        }
        $this->assertDatabaseCount('refunds', 1);
        $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk()->assertSee('Refund perlu');
        $this->post(route('admin.refunds.update', 1), ['action' => 'api'])->assertRedirect();
        $this->assertDatabaseHas('refunds', ['status' => 'berhasil']);
        $this->post(route('admin.refunds.update', 1), ['action' => 'api'])->assertStatus(409);
    }

    public function test_cabang_dan_penolakan_pengajuan(): void
    {
        $o = $this->order();
        $staff = User::where('role', 'staf')->first();
        $staff->update(['branch' => 'limo']);
        $m = Material::first();
        $balance = $m->stock;
        $this->actingAs($staff)->get(route('admin.orders.show', $o))->assertNotFound();
        $this->post(route('admin.materials.adjust', $m), ['type' => 'masuk', 'qty' => 10, 'branch' => 'minangkabau']);
        $this->assertDatabaseHas('stock_requests', ['branch' => 'limo', 'status' => 'menunggu']);
        $this->post(route('admin.stock.review', 1), ['decision' => 'disetujui'])->assertForbidden();
        $this->actingAs($this->admin())->post(route('admin.stock.review', 1), ['decision' => 'ditolak']);
        $this->assertSame(0.0, StockService::balance($m, 'limo'));
        $this->post(route('admin.materials.adjust', $m), ['type' => 'masuk', 'qty' => 12, 'branch' => 'limo']);
        $this->assertSame(12.0, StockService::balance($m, 'limo'));
        $this->assertSame($balance, $m->fresh()->stock);
    }

    public function test_grafik_satu_hari_berdasarkan_waktu_bayar(): void
    {
        $o = $this->order('dikonfirmasi');
        $day = today()->addDays(4);
        $o->update(['paid_at' => $day->copy()->setTime(8, 30), 'payment_status' => 'lunas']);
        $this->actingAs($this->admin())->get(route('admin.dashboard', ['dari' => $day->toDateString(), 'branch' => 'minangkabau']))
            ->assertOk()->assertViewHas('revenue', 150000)->assertViewHas('lastDays', fn ($hours) => count($hours) === 24 && $hours[8]['total'] == 150000);
    }

    public function test_reset_password_satu_kali(): void
    {
        Notification::fake();
        $u = User::where('role', 'customer')->first();
        $this->get(route('password.request'))->assertOk();
        $this->post(route('password.email'), ['email' => $u->email])->assertRedirect();
        $token = Notification::sent($u, ResetPassword::class)->first()->token;
        $this->get(route('password.reset', $token))->assertOk();
        $data = ['token' => $token, 'email' => $u->email, 'password' => 'tespassword123', 'password_confirmation' => 'tespassword123'];
        $this->post(route('password.update'), $data)->assertRedirect(route('login'));
        $this->post(route('password.update'), $data)->assertSessionHasErrors('email');
    }

    public function test_addon_berulang_pada_barang_berbeda(): void
    {
        $row = ['item_name' => 'Sepatu', 'qty' => 1, 'service_id' => Service::where('name', 'White Shoes')->value('id'),
            'addons' => [Service::where('name', 'Re-Touch Shoes')->value('id')]];
        $this->post(route('customer.orders.store'), ['email' => 'tes@example.org', 'customer_name' => 'Tamu', 'whatsapp' => '081234567890', 'items' => [$row, $row]])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Order::latest('id')->first()->items()->count());
    }

    public function test_pembayaran_sebelum_konfirmasi_masuk_antrean_refund_dan_callback(): void
    {
        $o = $this->order();
        config(['services.xendit.webhook_token' => 'mock', 'services.xendit.secret_key' => 'mock']);
        $headers = ['x-callback-token' => 'mock'];
        $payload = ['status' => 'PAID', 'id' => 'inv-before', 'external_id' => $o->code, 'paid_amount' => 150000, 'payment_request_id' => 'pr-test'];
        $this->postJson(route('webhooks.xendit'), $payload, $headers)->assertJson(['status' => 'refund_pending']);
        $this->assertSame('dibatalkan', $o->fresh()->status);
        $this->assertFalse($o->fresh()->canPay());
        $response = ['id' => 'rfd-test', 'reference_id' => 'refund-'.$o->code.'-1', 'status' => 'PENDING', 'amount' => 150000];
        Http::fake(['*/refunds' => Http::response($response)]);
        $this->actingAs($this->admin())->post(route('admin.refunds.update', 1), ['action' => 'api'])->assertRedirect();
        $this->assertDatabaseHas('refunds', ['status' => 'diproses']);
        auth()->logout();
        $this->postJson(route('webhooks.xendit'), ['event' => 'refund.succeeded', 'data' => $response], $headers)->assertJson(['status' => 'berhasil']);
        $this->postJson(route('webhooks.xendit'), $payload, $headers);
        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseHas('refunds', ['status' => 'berhasil']);
        $this->actingAs($this->admin())->get(route('admin.reports.index'))->assertOk()->assertSee('Refund berhasil');
        $this->assertStringContainsString('Refund berhasil', $this->get(route('admin.reports.csv'))->streamedContent());
        $this->get(route('admin.reports.pdf'))->assertOk();
    }

    public function test_invoice_aktif_gagal_ditutup_memblokir_kasir_dan_pembatalan(): void
    {
        $o = $this->order('dikonfirmasi');
        config(['services.xendit.secret_key' => 'mock']);
        Http::fake(['*/expire!' => Http::response([], 500), '*/v2/invoices/*' => Http::response(['status' => 'PENDING'])]);
        $o->update(['xendit_invoice_id' => 'inv-test', 'xendit_invoice_url' => 'https://checkout.xendit.co/test']);
        $this->patch($o->link('cancel'))->assertSessionHasErrors('status');
        $this->actingAs($this->admin())->post(route('admin.orders.verify-payment', $o), ['action' => 'lunas_kasir'])->assertSessionHasErrors('status');
        $this->assertSame('belum_bayar', $o->fresh()->payment_status);
        $this->assertSame('dikonfirmasi', $o->fresh()->status);
    }

    public function test_nominal_salah_tidak_menampilkan_sukses(): void
    {
        $o = $this->order('dikonfirmasi');
        $o->update(['xendit_invoice_id' => 'inv-test', 'xendit_invoice_url' => 'https://checkout.xendit.co/test', 'xendit_invoice_amount' => $o->total]);
        config(['services.xendit.secret_key' => 'mock']);
        Http::fake(['*/v2/invoices/*' => Http::response(['id' => 'inv-test', 'status' => 'PAID', 'paid_amount' => 123])]);
        $result = XenditService::createOrReuseInvoice($o);
        $this->assertFalse($result['ok']);
        $this->assertSame('belum_bayar', $o->fresh()->payment_status);
    }

    public function test_booking_ganda_dan_validasi_jadwal_kunjungan(): void
    {
        $data = ['customer_name' => 'Tamu', 'whatsapp' => '081234567890', 'email' => 'tamu@example.org', 'on_site' => '1',
            'booking_key' => (string) Str::uuid(),
            'items' => [['service_id' => Service::where('name', 'Carpet Regular')->value('id'), 'item_name' => 'Karpet', 'qty' => 2]]];
        $this->post(route('customer.orders.store'), $data)->assertSessionHasErrors(['visit_at', 'visit_address']);
        $data += ['visit_at' => today()->addDays(3)->format('Y-m-d\TH:i'), 'visit_address' => 'Jalan Kamboja 2'];
        $before = Order::count();
        $this->post(route('customer.orders.store'), $data)->assertSessionHasNoErrors();
        $this->post(route('customer.orders.store'), $data)->assertSessionHasErrors('booking_key');
        $this->assertSame($before + 1, Order::count());
        $this->assertSame('Jalan Kamboja 2', Order::latest('id')->first()->visit_address);
    }

    public function test_pengembalian_stok_lintas_periode_dan_layanan_terpakai(): void
    {
        $o = $this->order();
        $m = Material::first();
        $this->actingAs($this->admin());
        StockService::move($m, 'batal', 5, 'Kembali', $o);
        $this->assertSame(5.0,-$this->get(route('admin.reports.index'))->viewData('materials')->find($m->id)->stock_used);
        $service = $o->items()->first()->service;
        $this->delete(route('admin.services.destroy',$service))->assertSessionHas('error');
        $this->assertModelExists($service);
    }
}
