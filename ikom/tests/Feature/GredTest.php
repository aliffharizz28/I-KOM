<?php

namespace Tests\Feature;

use App\Http\Controllers\penilaianController;
use ReflectionMethod;
use Tests\TestCase;

/** UKM tiada gred A+. Skala gred ada di pengawal dan juga dalam skrip halaman penilaian. */
class GredTest extends TestCase
{
    public function test_gred_tertinggi_ialah_a(): void
    {
        $kira = new ReflectionMethod(penilaianController::class, 'calculateGrade');

        foreach ([100 => 'A', 90 => 'A', 80 => 'A', 79 => 'A-', 39 => 'F'] as $markah => $gred) {
            $this->assertSame($gred, $kira->invoke(app(penilaianController::class), $markah));
        }
    }

    public function test_halaman_penilaian_tidak_memaparkan_a_plus(): void
    {
        $this->assertStringNotContainsString("'A+'", file_get_contents(resource_path('views/penilaianMarkah.blade.php')));
    }
}
