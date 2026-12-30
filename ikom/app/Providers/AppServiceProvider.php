<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // DomPDF mencari folder awam sendiri; ikut folder awam sebenar (pelayan FTSM menggunakan folder lain)
        config(['dompdf.public_path' => public_path()]);
    }
}
