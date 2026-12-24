<?php

namespace App\Providers;

use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // "php artisan serve" ikut membaca config/php/upload.ini, jadi batas upload sama di semua laptop
        // tanpa mengubah php.ini. Pengaturan PHP yang sudah ada tetap dipakai.
        if ($this->app->runningInConsole()) {
            $_ENV['PHP_INI_SCAN_DIR'] = getenv('PHP_INI_SCAN_DIR') . PATH_SEPARATOR . config_path('php');
            ServeCommand::$passthroughVariables[] = 'PHP_INI_SCAN_DIR';
        }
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
