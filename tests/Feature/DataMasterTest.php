<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// CRUD tiga data master: kategori, layanan, akun admin/staf.
class DataMasterTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::where('role', 'admin')->first());
    }

    public function test_crud_kategori(): void
    {
        $this->post(route('admin.categories.store'), ['name' => 'Topi Premium', 'sort_order' => 9, 'is_active' => 1])
            ->assertRedirect(route('admin.categories.index'));
        $category = Category::where('slug', 'topi-premium')->firstOrFail();

        $this->put(route('admin.categories.update', $category), ['name' => 'Topi', 'slug' => 'topi', 'sort_order' => 3])
            ->assertRedirect();
        $this->assertFalse($category->fresh()->is_active);

        $this->delete(route('admin.categories.destroy', $category))->assertRedirect();
        $this->assertModelMissing($category);
    }

    public function test_kategori_yang_masih_dipakai_tidak_bisa_dihapus(): void
    {
        $sepatu = Category::where('slug', 'sepatu')->first();

        $this->delete(route('admin.categories.destroy', $sepatu))->assertSessionHas('error');
        $this->assertModelExists($sepatu);
    }

    public function test_crud_layanan_dan_validasi(): void
    {
        $data = ['name' => 'Unyellowing', 'category_id' => Category::where('slug', 'sepatu')->value('id'), 'price' => 60000, 'unit' => 'pcs', 'duration_days' => 3, 'is_active' => 1, 'is_addon' => 1];

        $this->post(route('admin.services.store'), $data)->assertRedirect(route('admin.services.index'));
        $service = Service::where('name', 'Unyellowing')->firstOrFail();
        $this->assertTrue($service->is_addon);

        $this->put(route('admin.services.update', $service), ['price' => 70000] + $data)->assertRedirect();
        $this->assertSame(70000, $service->fresh()->price);

        $this->delete(route('admin.services.destroy', $service))->assertRedirect();
        $this->assertModelMissing($service);

        // Validasi: harga minus dan harga maksimal lebih kecil dari harga ditolak
        $this->post(route('admin.services.store'), ['price' => -1, 'price_max' => 10] + $data)
            ->assertSessionHasErrors(['price']);
        $this->post(route('admin.services.store'), ['price' => 50000, 'price_max' => 40000] + $data)
            ->assertSessionHasErrors(['price_max']);
    }

    public function test_crud_akun_staf(): void
    {
        $this->post(route('admin.users.store'), [
            'name' => 'Staf Baru', 'email' => 'stafbaru@mrsshoebag.com', 'role' => 'staf',
            'password' => 'rahasia1', 'password_confirmation' => 'rahasia1',
        ])->assertRedirect(route('admin.users.index'));
        $staf = User::where('email', 'stafbaru@mrsshoebag.com')->firstOrFail();

        $this->put(route('admin.users.update', $staf), ['name' => 'Staf Ganti', 'email' => $staf->email, 'role' => 'staf'])
            ->assertRedirect();
        $this->assertSame('Staf Ganti', $staf->fresh()->name);

        $this->delete(route('admin.users.destroy', $staf))->assertRedirect();
        $this->assertModelMissing($staf);
    }

    public function test_admin_tidak_bisa_menghapus_akunnya_sendiri(): void
    {
        $me = auth()->user();

        $this->delete(route('admin.users.destroy', $me))->assertSessionHas('error');
        $this->assertModelExists($me);
    }

    public function test_pencarian_filter_dan_urutan_layanan(): void
    {
        $this->get(route('admin.services.index', ['q' => 'suede']))->assertOk()->assertSee('Suede')->assertDontSee('Helm Clean');
        $this->get(route('admin.services.index', ['urut' => 'termahal', 'jenis' => 'tambahan']))->assertOk()->assertSee('Coloring Bag');
    }
}
