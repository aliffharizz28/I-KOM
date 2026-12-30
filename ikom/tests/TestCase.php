<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    // RefreshDatabase memadam semua jadual. Hentikan ujian jika ia menghala ke
    // pangkalan data sebenar, contohnya apabila config telah di-cache.
    public function createApplication()
    {
        $app  = parent::createApplication();
        $nama = $app['config']->get('database.connections.' . $app['config']->get('database.default') . '.database');

        if ($nama !== ':memory:' && !str_ends_with((string) $nama, '_test')) {
            throw new RuntimeException("Ujian dihentikan: pangkalan data '$nama' bukan pangkalan data ujian.");
        }

        return $app;
    }
}
