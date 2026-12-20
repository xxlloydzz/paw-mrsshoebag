<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        // Pakai @rupiah($angka) di Blade -> "Rp 50.000"
        Blade::directive('rupiah', function ($expression) {
            return "<?php echo 'Rp&nbsp;' . number_format((int) ($expression), 0, ',', '.'); ?>";
        });
    }
}
