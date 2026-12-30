<?php

use App\Models\kehadiran;
use App\Models\pengguna;
use App\Models\perjumpaan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Dua SIG (S1, S2) dalam satu sesi aktif. Setiap SIG ada penyelaras, MT dan pelajar biasa.
beforeEach(function () {
    DB::table('sig')->insert([
        ['fld_sig_id' => 'S1', 'fld_sig_nama' => 'SIG 1'],
        ['fld_sig_id' => 'S2', 'fld_sig_nama' => 'SIG 2'],
    ]);
    foreach ([1 => ['Semester 1', false], 2 => ['Semester 2', true]] as $id => [$semester, $aktif]) {
        DB::table('kursus')->insert([
            'fld_krs_id' => $id, 'fld_krs_nama' => 'Inovasi Digital', 'fld_krs_semester' => $semester,
            'fld_krs_tahun' => '2026/2027', 'fld_krs_aktif' => $aktif,
        ]);
    }

    $this->pengguna = [];
    $tambah = function (string $kunci, int $role) {
        $id = DB::table('pengguna')->insertGetId([
            'fld_user_nama' => $kunci, 'fld_user_email' => "$kunci@example.test",
            'fld_user_pass' => 'x', 'fld_user_role' => $role,
        ], 'fld_user_id');
        $this->pengguna[$kunci] = pengguna::findOrFail($id);

        return $id;
    };

    $tambah('admin', 1);
    foreach (['S1', 'S2'] as $sig) {
        DB::table('penyelarassig')->insert(['fld_user_id' => $tambah("penyelaras$sig", 2), 'fld_sig_id' => $sig]);
        foreach (['mt' => 1, 'pelajar' => 0, 'rakan' => 0] as $jenis => $mt) {
            DB::table('pelajar')->insert([
                'fld_pel_nomat' => strtoupper("$jenis$sig"), 'fld_pel_tahun' => '1', 'fld_pel_jurusan' => 'Sains Komputer',
                'fld_user_id' => $tambah("$jenis$sig", 3), 'fld_pel_mt' => $mt,
            ]);
            DB::table('pendaftaran_pelajar')->insert([
                'fld_pel_nomat' => strtoupper("$jenis$sig"), 'fld_krs_id' => 2, 'fld_sig_id' => $sig,
            ]);
        }
    }

    $this->perjumpaan = fn (array $ubah = []) => perjumpaan::create($ubah + [
        'fld_meet_topik' => 'Minggu 1', 'fld_meet_tarikh' => '2026-10-01', 'fld_meet_verify' => 0,
        'fld_sig_id' => 'S1', 'fld_krs_id' => 2,
    ])->fld_meet_id;
    $this->sebagai = fn (string $kunci) => $this->actingAs($this->pengguna[$kunci]);
});

// --- Simpan kehadiran ---

test('MT boleh merekod kehadiran SIG sendiri', function () {
    $id = ($this->perjumpaan)();

    ($this->sebagai)('mtS1')->post("/kehadiran/rekod/$id", ['kehadiran' => ['PELAJARS1' => 'Hadir', 'RAKANS1' => 'Tidak Hadir']])
        ->assertSessionHas('success');

    expect(kehadiran::where('fld_meet_id', $id)->pluck('fld_hdr_status', 'fld_pel_nomat')->all())
        ->toBe(['PELAJARS1' => 'Hadir', 'RAKANS1' => 'Tidak Hadir']);
});

test('pengguna lain tidak boleh merekod kehadiran', function (string $siapa) {
    $id = ($this->perjumpaan)();

    ($this->sebagai)($siapa)->post("/kehadiran/rekod/$id", ['kehadiran' => ['PELAJARS1' => 'Hadir']]);

    expect(kehadiran::count())->toBe(0);
})->with(['pelajarS1', 'mtS2', 'pelajarS2', 'penyelarasS1', 'admin']);

test('kehadiran dikunci selepas perjumpaan disahkan', function () {
    $id = ($this->perjumpaan)(['fld_meet_verify' => 1]);

    ($this->sebagai)('mtS1')->post("/kehadiran/rekod/$id", ['kehadiran' => ['PELAJARS1' => 'Hadir']])->assertSessionHas('error');

    expect(kehadiran::count())->toBe(0);
});

test('kehadiran sesi lama tidak boleh diubah', function () {
    $id = ($this->perjumpaan)(['fld_krs_id' => 1]);

    ($this->sebagai)('mtS1')->post("/kehadiran/rekod/$id", ['kehadiran' => ['PELAJARS1' => 'Hadir']])->assertSessionHas('error');

    expect(kehadiran::count())->toBe(0);
});

test('pelajar SIG lain diabaikan dan status tidak sah ditolak', function () {
    $id = ($this->perjumpaan)();

    ($this->sebagai)('mtS1')->post("/kehadiran/rekod/$id", ['kehadiran' => ['PELAJARS2' => 'Hadir']]);
    ($this->sebagai)('mtS1')->post("/kehadiran/rekod/$id", ['kehadiran' => ['PELAJARS1' => 'Mungkin']])->assertSessionHasErrors();

    expect(kehadiran::count())->toBe(0);
});

// --- Lihat, cipta, padam dan sahkan perjumpaan ---

test('hanya MT dan penyelaras SIG berkenaan boleh membuka rekod kehadiran', function (string $siapa, bool $boleh) {
    $id = ($this->perjumpaan)();

    $respons = ($this->sebagai)($siapa)->get("/kehadiran/rekod/$id");

    $boleh ? $respons->assertOk()->assertSee('PELAJARS1') : $respons->assertRedirect(route('kehadiran'));
})->with([['mtS1', true], ['penyelarasS1', true], ['pelajarS1', false], ['mtS2', false], ['penyelarasS2', false]]);

test('hanya MT boleh mencipta perjumpaan', function (string $siapa, int $jumlah) {
    ($this->sebagai)($siapa)->post('/kehadiran/perjumpaan', ['topik' => 'Baru', 'tarikh' => '2026-10-08']);

    expect(perjumpaan::where('fld_sig_id', 'S1')->count())->toBe($jumlah);
})->with([['mtS1', 1], ['pelajarS1', 0], ['penyelarasS1', 0]]);

test('hanya MT SIG berkenaan boleh memadam perjumpaan', function (string $siapa, int $baki) {
    ($this->perjumpaan)();

    ($this->sebagai)($siapa)->delete('/kehadiran/perjumpaan/' . perjumpaan::first()->fld_meet_id);

    expect(perjumpaan::count())->toBe($baki);
})->with([['mtS1', 0], ['pelajarS1', 1], ['mtS2', 1]]);

test('hanya penyelaras SIG berkenaan boleh mengesahkan perjumpaan', function (string $siapa, int $disahkan) {
    $id = ($this->perjumpaan)();

    ($this->sebagai)($siapa)->post("/kehadiran/sahkan/$id");

    expect((int) perjumpaan::find($id)->fld_meet_verify)->toBe($disahkan);
})->with([['penyelarasS1', 1], ['penyelarasS2', 0], ['mtS1', 0]]);

// --- Fail penghantaran ---

test('fail penghantaran hanya untuk ahli kumpulan dan penyelaras SIG', function (?string $siapa, int $status) {
    $this->app->useStoragePath($storan = sys_get_temp_dir() . '/ikom-ujian-' . uniqid());
    mkdir($folder = "$storan/app/private/lampiran_penghantaran", 0777, true);
    mkdir("$storan/framework/views", 0777, true);
    file_put_contents("$folder/1700000000_kerja.pdf", 'kandungan');

    try {
        $tugasan = DB::table('tugasan')->insertGetId([
            'fld_tgs_nama' => 'T1', 'fld_tgs_desc' => '-', 'fld_tgs_tarikh' => '2026-10-10', 'fld_sig_id' => 'S1', 'fld_krs_id' => 2,
        ], 'fld_tgs_id');
        // pelajarS1 menghantar bersama mtS1; rakanS1 bukan ahli kumpulan
        foreach (['PELAJARS1', 'MTS1'] as $i => $nomat) {
            DB::table('penghantaran')->insert([
                'fld_pgh_id' => $i + 1, 'fld_pgh_fail' => '1700000000_kerja.pdf', 'fld_pel_nomat' => $nomat, 'fld_tgs_id' => $tugasan,
            ]);
        }

        if ($siapa) ($this->sebagai)($siapa);
        $this->get('/file/penghantaran/1700000000_kerja.pdf')->assertStatus($status);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($storan);
    }
})->with([
    ['pelajarS1', 200], ['mtS1', 200], ['penyelarasS1', 200],
    ['rakanS1', 404], ['pelajarS2', 404], ['penyelarasS2', 404], ['admin', 404], [null, 302],
]);

// --- Lampiran tugasan ---

test('pautan lampiran hanya memaparkan lampiran tugasan', function (string $laluan, int $status) {
    $this->app->useStoragePath($storan = sys_get_temp_dir() . '/ikom-ujian-' . uniqid());
    mkdir($folder = "$storan/app/private/lampiran_tugasan", 0777, true);
    mkdir("$storan/framework/views", 0777, true);
    file_put_contents("$folder/1700000000_soalan 1.pdf", 'kandungan');
    file_put_contents("$folder/tiada_rekod.pdf", 'rahsia');
    file_put_contents("$storan/rahsia.txt", 'rahsia');

    try {
        DB::table('tugasan')->insert([
            'fld_tgs_nama' => 'T1', 'fld_tgs_desc' => '-', 'fld_tgs_tarikh' => '2026-10-10',
            'fld_tgs_file' => '1700000000_soalan 1.pdf', 'fld_sig_id' => 'S1', 'fld_krs_id' => 2,
        ]);

        ($this->sebagai)('pelajarS1')->get("/file/tugasan/$laluan")->assertStatus($status);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($storan);
    }
})->with([
    'lampiran sebenar'       => ['1700000000_soalan%201.pdf', 200],
    'fail tanpa rekod'       => ['tiada_rekod.pdf', 404],
    'keluar folder (Windows)' => ['..%5C..%5C..%5Crahsia.txt', 404],
    'keluar folder (Linux)'  => ['..%2F..%2F..%2Frahsia.txt', 404],
]);
