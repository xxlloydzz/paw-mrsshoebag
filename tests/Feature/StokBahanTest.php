<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// Stok bahan: CRUD, catat keluar-masuk, dan pemotongan otomatis saat pesanan dikerjakan.
class StokBahanTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private Material $bahan;

    private Service $layanan;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->masukSebagai('staf');

        // Satu layanan dengan takaran yang pasti, supaya hitungannya mudah dicek.
        $this->bahan = Material::create(['name' => 'Bahan Uji', 'unit' => 'ml', 'stock' => 100, 'min_stock' => 20]);
        $this->layanan = Service::where('name', 'White Shoes')->first();
        $this->layanan->materials()->sync([$this->bahan->id => ['qty' => 30]]);
    }

    private function masukSebagai(string $role): void
    {
        $this->actingAs(User::where('role', $role)->first());
    }

    private function pesanan(float $qty, array $addons = []): Order
    {
        return BookingService::create([
            'customer_name' => 'Tamu', 'whatsapp' => '081234567890',
            'items' => [['service_id' => $this->layanan->id, 'item_name' => 'Sneakers', 'qty' => $qty, 'addons' => $addons]],
        ], ['status' => 'dikonfirmasi']);
    }

    private function ubahStatus(Order $order, string $status): TestResponse
    {
        return $this->put(route('admin.orders.update', $order), ['status' => $status, 'payment_status' => 'belum_bayar', 'total' => $order->total]);
    }

    private function stok(): float
    {
        return $this->bahan->fresh()->stock;
    }

    public function test_stok_berkurang_sekali_saat_pesanan_mulai_dikerjakan(): void
    {
        $order = $this->pesanan(2);

        $this->ubahStatus($order, 'dikonfirmasi');
        $this->assertSame(100.0, $this->stok()); // belum dikerjakan

        $this->ubahStatus($order, 'diproses');
        $this->assertSame(40.0, $this->stok()); // 2 pasang x 30 ml

        $this->ubahStatus($order, 'siap_diambil');
        $this->ubahStatus($order, 'selesai')->assertSessionHasErrors('status');
        $this->assertSame(40.0, $this->stok()); // tidak dipotong lagi

        $this->assertDatabaseHas('stock_movements', ['material_id' => $this->bahan->id, 'order_id' => $order->id, 'type' => 'pakai', 'amount' => -60, 'stock_after' => 40]);
        $this->get(route('admin.orders.show', $order))->assertSee('Bahan yang dipakai');
    }

    public function test_treatment_tambahan_ikut_memotong_stok(): void
    {
        $retouch = Service::where('name', 'Re-Touch Shoes')->first();
        $retouch->materials()->sync([$this->bahan->id => ['qty' => 5]]);

        $this->ubahStatus($this->pesanan(2, [$retouch->id]), 'diproses');
        $this->assertSame(30.0, $this->stok()); // 2 x (30 + 5) = 70
    }

    public function test_stok_kurang_menahan_perubahan_status(): void
    {
        $order = $this->pesanan(4); // butuh 120 ml, stok 100 ml

        $this->ubahStatus($order, 'diproses')->assertSessionHasErrors('status');
        $this->assertStringContainsString('Bahan Uji (butuh 120 ml, sisa 100 ml)', session('errors')->first('status'));
        $this->assertSame('dikonfirmasi', $order->fresh()->status);
        $this->assertSame(100.0, $this->stok());
    }

    public function test_stok_tidak_berubah_saat_status_mundur_ditolak(): void
    {
        $order = $this->pesanan(1);
        $this->ubahStatus($order, 'diproses');
        $this->ubahStatus($order->fresh(), 'dikonfirmasi')->assertSessionHasErrors('status');
        $this->assertSame(70.0, $this->stok());

        $this->ubahStatus($order->fresh(), 'diproses');
        $this->assertSame(70.0, $this->stok());

        $this->ubahStatus($order->fresh(), 'dibatalkan'); // bahannya sudah terpakai
        $this->assertSame(70.0, $this->stok());
        $this->ubahStatus($order->fresh(), 'diproses'); // dilanjutkan lagi: tidak dipotong dua kali
        $this->assertSame(70.0, $this->stok());
    }

    private function approve(float $before): void
    {
        $this->assertSame($before, $this->stok());
        $id = DB::table('stock_requests')->max('id');
        $this->masukSebagai('admin');
        $this->post(route('admin.stock.review', $id), ['decision' => 'disetujui'])->assertRedirect();
        $this->post(route('admin.stock.review', $id), ['decision' => 'disetujui'])->assertStatus(409);
        $this->masukSebagai('staf');
    }

    public function test_staf_mencatat_stok_masuk_rusak_dan_hitung_ulang(): void
    {
        $url = route('admin.materials.adjust', $this->bahan);

        $this->post($url, ['type' => 'masuk', 'qty' => 50.5])->assertSessionHasNoErrors();
        $this->approve(100);
        $this->assertSame(150.5, $this->stok());

        $this->post($url, ['type' => 'keluar', 'qty' => 10, 'note' => 'Botol tumpah']);
        $this->approve(150.5);
        $this->assertSame(140.5, $this->stok());

        $this->post($url, ['type' => 'koreksi', 'qty' => 120, 'note' => 'Hitung akhir bulan']);
        $this->approve(140.5);
        $this->assertSame(120.0, $this->stok());

        $this->get(route('admin.materials.show', $this->bahan))->assertOk()->assertSee('Botol tumpah')->assertSee('-20,5 ml');
        $this->assertDatabaseHas('stock_movements', ['type' => 'koreksi', 'amount' => -20.5, 'user_id' => User::where('role', 'admin')->first()->id]);
    }

    public function test_catatan_stok_yang_tidak_valid_ditolak(): void
    {
        $url = route('admin.materials.adjust', $this->bahan);

        $this->post($url, ['type' => 'masuk', 'qty' => 0])->assertSessionHasErrors('qty');
        $this->post($url, ['type' => 'keluar', 'qty' => 5])->assertSessionHasErrors('note'); // alasan wajib
        $this->post($url, ['type' => 'keluar', 'qty' => 101, 'note' => 'x'])->assertSessionHasErrors('qty'); // stok jadi minus
        $this->post($url, ['type' => 'pakai', 'qty' => 5])->assertSessionHasErrors('type'); // jenis otomatis, tidak boleh manual
        $this->assertSame(100.0, $this->stok());
    }

    public function test_staf_tidak_bisa_mengelola_data_bahan(): void
    {
        $this->get(route('admin.materials.index'))->assertOk()->assertSee('Bahan Uji')->assertDontSee('Tambah bahan');
        $this->get(route('admin.materials.create'))->assertForbidden();
        $this->post(route('admin.materials.store'), ['name' => 'X', 'unit' => 'ml', 'min_stock' => 0])->assertForbidden();
        $this->put(route('admin.materials.update', $this->bahan), ['name' => 'X', 'unit' => 'ml', 'min_stock' => 0])->assertForbidden();
        $this->delete(route('admin.materials.destroy', $this->bahan))->assertForbidden();

        $this->masukSebagai('customer');
        $this->get(route('admin.materials.index'))->assertForbidden();
        $this->post(route('admin.materials.adjust', $this->bahan), ['type' => 'masuk', 'qty' => 5])->assertForbidden();
    }

    public function test_admin_crud_bahan(): void
    {
        $this->masukSebagai('admin');

        $this->post(route('admin.materials.store'), ['name' => 'Lem sol', 'unit' => 'gram', 'min_stock' => 50, 'stock' => 200])->assertRedirect(route('admin.materials.index'));
        $lem = Material::where('name', 'Lem sol')->firstOrFail();
        $this->assertSame(200.0, $lem->stock);
        $this->assertSame('Stok awal', $lem->movements()->first()->note);

        $this->post(route('admin.materials.store'), ['name' => 'Lem sol', 'unit' => 'liter', 'min_stock' => -1])->assertSessionHasErrors(['name', 'unit', 'min_stock']);

        // Stok tidak bisa diubah diam-diam lewat form ubah
        $this->put(route('admin.materials.update', $lem), ['name' => 'Lem sepatu', 'unit' => 'gram', 'min_stock' => 60, 'stock' => 9999])->assertRedirect();
        $this->assertSame('Lem sepatu', $lem->fresh()->name);
        $this->assertSame(200.0, $lem->fresh()->stock);

        $this->delete(route('admin.materials.destroy', $lem))->assertRedirect();
        $this->assertModelExists($lem);
        $empty = Material::create(['name' => 'Kosong', 'unit' => 'ml']);
        $this->delete(route('admin.materials.destroy', $empty));
        $this->assertModelMissing($empty);

        $this->delete(route('admin.materials.destroy', $this->bahan))->assertSessionHas('error'); // masih dipakai layanan
        $this->assertModelExists($this->bahan);
    }

    public function test_admin_mengatur_takaran_di_form_layanan(): void
    {
        $this->masukSebagai('admin');
        $this->get(route('admin.services.edit', $this->layanan))->assertOk()->assertSee('Takaran bahan');

        $data = $this->layanan->only('name', 'category_id', 'price', 'unit', 'duration_days') + ['is_active' => 1];
        $lain = Material::where('name', 'Deodorizer')->first();

        $this->put(route('admin.services.update', $this->layanan), $data + ['materials' => [$this->bahan->id => 45, $lain->id => '']])->assertSessionHasNoErrors();
        $this->assertEquals([$this->bahan->id => 45], $this->layanan->materials()->pluck('qty', 'materials.id')->all());

        $this->put(route('admin.services.update', $this->layanan), $data + ['materials' => [$this->bahan->id => -5]])->assertSessionHasErrors('materials.'.$this->bahan->id);
    }

    public function test_peringatan_stok_menipis_dan_laporan_stok(): void
    {
        $this->ubahStatus($this->pesanan(3), 'diproses'); // sisa 10 ml, batas minimum 20 ml

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Stok bahan menipis')->assertSee('Bahan Uji');
        $this->get(route('admin.materials.index', ['stok' => 'menipis', 'urut' => 'tersedikit']))->assertSee('Bahan Uji')->assertDontSee('Desinfektan');

        $this->masukSebagai('admin');
        $laporan = $this->get(route('admin.reports.index'))->assertOk()->viewData('materials')->firstWhere('name', 'Bahan Uji');
        $this->assertSame(90.0, $laporan->stock_used);
        $this->assertStringContainsString('"Bahan Uji";ml;0;90;10;20', $this->get(route('admin.reports.csv'))->streamedContent());
        $this->get(route('admin.reports.pdf'))->assertOk();
    }
}
