<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
 // ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

// Dua SIG (S1, S2) dalam satu sesi aktif. Setiap SIG ada penyelaras, MT dan pelajar biasa.
function sediaDuaSig($ujian): void
{
    Illuminate\Support\Facades\DB::table('sig')->insert([
        ['fld_sig_id' => 'S1', 'fld_sig_nama' => 'SIG 1'],
        ['fld_sig_id' => 'S2', 'fld_sig_nama' => 'SIG 2'],
    ]);
    foreach ([1 => ['Semester 1', false], 2 => ['Semester 2', true]] as $id => [$semester, $aktif]) {
        Illuminate\Support\Facades\DB::table('kursus')->insert([
            'fld_krs_id' => $id, 'fld_krs_nama' => 'Inovasi Digital', 'fld_krs_semester' => $semester,
            'fld_krs_tahun' => '2026/2027', 'fld_krs_aktif' => $aktif,
        ]);
    }

    $ujian->pengguna = [];
    $tambah = function (string $kunci, int $role) use ($ujian) {
        $id = Illuminate\Support\Facades\DB::table('pengguna')->insertGetId([
            'fld_user_nama' => $kunci, 'fld_user_email' => "$kunci@example.test",
            'fld_user_pass' => 'x', 'fld_user_role' => $role,
        ], 'fld_user_id');
        $ujian->pengguna[$kunci] = App\Models\pengguna::findOrFail($id);

        return $id;
    };

    $tambah('admin', 1);
    foreach (['S1', 'S2'] as $sig) {
        Illuminate\Support\Facades\DB::table('penyelarassig')->insert(['fld_user_id' => $tambah("penyelaras$sig", 2), 'fld_sig_id' => $sig]);
        foreach (['mt' => 1, 'pelajar' => 0, 'rakan' => 0] as $jenis => $mt) {
            Illuminate\Support\Facades\DB::table('pelajar')->insert([
                'fld_pel_nomat' => strtoupper("$jenis$sig"), 'fld_pel_tahun' => '1', 'fld_pel_jurusan' => 'Sains Komputer',
                'fld_user_id' => $tambah("$jenis$sig", 3), 'fld_pel_mt' => $mt,
            ]);
            Illuminate\Support\Facades\DB::table('pendaftaran_pelajar')->insert([
                'fld_pel_nomat' => strtoupper("$jenis$sig"), 'fld_krs_id' => 2, 'fld_sig_id' => $sig,
            ]);
        }
    }

    $ujian->perjumpaan = fn (array $ubah = []) => App\Models\perjumpaan::create($ubah + [
        'fld_meet_topik' => 'Minggu 1', 'fld_meet_tarikh' => '2026-10-01', 'fld_meet_verify' => 0,
        'fld_sig_id' => 'S1', 'fld_krs_id' => 2,
    ])->fld_meet_id;
    $ujian->sebagai = fn (string $kunci) => $ujian->actingAs($ujian->pengguna[$kunci]);
}
