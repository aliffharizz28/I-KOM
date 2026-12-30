<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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

        // Had cubaan. Had setiap IP lebih longgar kerana ramai pelajar berkongsi satu IP Wi-Fi kampus.
        $emel = fn (Request $r) => is_string($r->input('email')) ? Str::lower(Str::limit(trim($r->input('email')), 255, '')) : '';
        $terlaluKerap = fn (Request $r, array $pengepala) => back()
            ->withErrors(['email' => 'Terlalu banyak cubaan. Sila cuba lagi dalam ' . ($pengepala['Retry-After'] ?? 60) . ' saat.'])
            ->withInput(['email' => $emel($r)]);

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by('login|' . $emel($r) . '|' . $r->ip())->response($terlaluKerap),
            Limit::perHour(30)->by('login-jam|' . $emel($r) . '|' . $r->ip())->response($terlaluKerap),
            Limit::perMinute(100)->by('login-ip|' . $r->ip())->response($terlaluKerap),
        ]);
        RateLimiter::for('kata-laluan', fn (Request $r) => [
            Limit::perMinutes(5, 3)->by($r->path() . '|' . $emel($r) . '|' . $r->ip())->response($terlaluKerap),
            Limit::perMinutes(5, 20)->by($r->path() . '|ip|' . $r->ip())->response($terlaluKerap),
        ]);
    }
}
