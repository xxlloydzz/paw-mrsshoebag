<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Memastikan admin, staf, dan customer punya hak akses yang berbeda.
class HakAksesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_halaman_publik_bisa_dibuka_tanpa_login(): void
    {
        $this->get('/')->assertOk()->assertSee('Mau treatment apa hari ini?');
        $this->get(route('customer.orders.create'))->assertOk();
        $this->get(route('login'))->assertOk();
    }

    public function test_login_mengarahkan_sesuai_peran(): void
    {
        $this->post(route('login'), ['email' => 'admin@mrsshoebag.com', 'password' => 'admin123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'));

        $this->post(route('login'), ['email' => 'staf@mrsshoebag.com', 'password' => 'staf123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->post(route('logout'));

        $this->post(route('login'), ['email' => 'budi@example.com', 'password' => 'password'])
            ->assertRedirect(route('customer.dashboard'));
    }

    public function test_password_salah_ditolak(): void
    {
        $this->from(route('login'))
            ->post(route('login'), ['email' => 'staf@mrsshoebag.com', 'password' => 'salah'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_bisa_membuka_semua_menu(): void
    {
        $this->actingAs($this->user('admin@mrsshoebag.com'));

        foreach (['admin.dashboard', 'admin.orders.index', 'admin.reports.index', 'admin.services.index', 'admin.categories.index', 'admin.customers.index', 'admin.users.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('admin.dashboard'))->assertSee('Pendapatan lunas, 30 hari');
    }

    public function test_staf_hanya_bisa_membuka_dashboard_dan_pesanan(): void
    {
        $this->actingAs($this->user('staf@mrsshoebag.com'));

        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Pendapatan lunas, 30 hari');
        $this->get(route('admin.orders.index'))->assertOk();

        foreach (['admin.reports.index', 'admin.reports.csv', 'admin.services.index', 'admin.categories.index', 'admin.customers.index', 'admin.users.index'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
    }

    public function test_customer_tidak_bisa_membuka_panel_toko(): void
    {
        $this->actingAs($this->user('budi@example.com'));

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.orders.index'))->assertForbidden();
        $this->get(route('customer.dashboard'))->assertOk();
    }

    public function test_tamu_diarahkan_ke_login_saat_membuka_panel(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_pendaftaran_selalu_menjadi_customer(): void
    {
        $this->post(route('register'), [
            'name' => 'Coba Daftar',
            'email' => 'coba@example.com',
            'phone' => '081234567890',
            'password' => 'rahasia1',
            'password_confirmation' => 'rahasia1',
            'role' => 'admin', // dicoba diakali, tetap harus jadi customer
        ])->assertRedirect(route('customer.dashboard'));

        $this->assertSame('customer', User::where('email', 'coba@example.com')->value('role'));
    }
}
