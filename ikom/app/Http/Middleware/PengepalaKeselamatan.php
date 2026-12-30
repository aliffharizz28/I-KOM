<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PengepalaKeselamatan
{
    // 'unsafe-inline' masih diperlukan kerana halaman menggunakan onclick dan <script> dalam Blade
    private const CSP = "default-src 'self'; "
        . "script-src 'self' 'unsafe-inline'; "
        . "style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com; "
        . "font-src 'self' https://cdnjs.cloudflare.com https://fonts.gstatic.com; "
        . "img-src 'self' data: blob:; connect-src 'self'; frame-src 'self'; object-src 'none'; "
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);

        header_remove('X-Powered-By');
        $respons->headers->set('X-Content-Type-Options', 'nosniff');
        $respons->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $respons->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        $jenis = (string) $respons->headers->get('Content-Type', 'text/html');
        $respons->headers->set(
            'Content-Security-Policy',
            str_starts_with(strtolower($jenis), 'text/html') ? self::CSP : "frame-ancestors 'self'"
        );

        // Halaman pengguna tidak disimpan dalam pelayar, penting pada komputer makmal yang dikongsi
        if ($request->user()) {
            $respons->headers->set('Cache-Control', 'no-store, private');
        }

        return $respons;
    }
}
