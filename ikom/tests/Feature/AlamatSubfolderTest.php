<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Pelayan FTSM menghidangkan I-KOM di bawah /<matrik>, jadi alamat seperti fetch('/tugasan')
 * akan tersasar keluar dari aplikasi. Guna route() atau url().
 */
class AlamatSubfolderTest extends TestCase
{
    public function test_tiada_alamat_mutlak_dalam_paparan_dan_skrip(): void
    {
        $corak = '#(fetch\(\s*|(href|src|action)\s*=\s*|(Url|URL)\s*=[^;\n]*|\?\s*|:\s*)["\'`]/(?!/)[a-zA-Z]#';
        $salah = [];

        foreach (Finder::create()->files()->in([resource_path('views'), public_path('js')])->name(['*.php', '*.js']) as $fail) {
            foreach (file($fail->getPathname()) as $i => $baris) {
                if (preg_match($corak, $baris)) {
                    $salah[] = $fail->getFilename().':'.($i + 1).' '.trim($baris);
                }
            }
        }

        $this->assertSame([], $salah);
    }
}
