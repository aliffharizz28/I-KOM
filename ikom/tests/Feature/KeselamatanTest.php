<?php

use App\Models\penghantaran;
use App\Models\pengguna;
use App\Models\subkriteria;
use App\Models\tugasan;
use App\Support\Excel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    sediaDuaSig($this);
    Storage::fake('local');

    // Pangkalan data sebenar menggunakan auto-increment untuk penghantaran; migrasi asal tidak
    Schema::drop('penghantaran');
    Schema::create('penghantaran', function (Blueprint $t) {
        $t->id('fld_pgh_id');
        $t->string('fld_pgh_fail');
        $t->string('fld_pel_nomat');
        $t->unsignedBigInteger('fld_tgs_id');
        $t->integer('fld_pgh_markah')->nullable();
        $t->timestamps();
    });

    $this->tugasan = fn (array $ubah = []) => tugasan::create($ubah + [
        'fld_tgs_nama' => 'T1', 'fld_tgs_desc' => '-', 'fld_tgs_tarikh' => now()->addWeek()->toDateString(),
        'fld_tgs_jenis' => 'Berkumpulan', 'fld_tgs_status' => 'Aktif', 'is_published' => 1,
        'fld_sig_id' => 'S1', 'fld_krs_id' => 2,
    ])->fld_tgs_id;
    $this->hantar = fn (string $siapa, int $id, array $ahli = []) => ($this->sebagai)($siapa)->post('/tugasanPelajar', [
        'tugasan_id' => $id, 'tugasan_file' => UploadedFile::fake()->create('kerja.pdf', 10, 'application/pdf'), 'group_members' => $ahli,
    ]);
    $this->borang = fn (array $ubah = []) => $ubah + [
        'tugasan_title' => 'T1', 'tugasan_desc' => 'x', 'due_date' => now()->addWeek()->toDateString(), 'tugasan_jenis' => 'Individu',
    ];
    $this->kriteria = fn (string $markah = '20') => DB::table('kriteria')->insertGetId(
        ['fld_krit_nama' => 'K', 'fld_krit_markah' => $markah], 'fld_krit_id'
    );
});

// --- Tugasan: penyelaras hanya mengurus tugasan SIG sendiri dalam sesi aktif ---

test('penyelaras tidak boleh mengubah tugasan SIG atau sesi lain', function (string $siapa, array $ubah) {
    $id = ($this->tugasan)($ubah);
    ($this->sebagai)($siapa);

    $this->put("/tugasan/$id", ($this->borang)(['tugasan_title' => 'Digodam']))->assertNotFound();
    $this->post("/tugasan/toggle-publish/$id")->assertNotFound();
    $this->delete("/tugasan/$id")->assertNotFound();

    $tugasan = tugasan::find($id);
    expect($tugasan->fld_tgs_nama)->toBe('T1')->and((int) $tugasan->is_published)->toBe(1);
})->with([
    'SIG lain'  => ['penyelarasS2', []],
    'sesi lama' => ['penyelarasS1', ['fld_krs_id' => 1]],
]);

test('memadam atau menamakan semula tugasan tidak mengubah rubrik SIG lain', function () {
    $krit = ($this->kriteria)();
    $sub  = subkriteria::create(['fld_sub_nama' => 'T1'])->fld_sub_id;
    foreach (['S1', 'S2'] as $sig) {
        DB::table('sig_subkriteria')->insert(['fld_sig_id' => $sig, 'fld_krit_id' => $krit, 'fld_sub_id' => $sub, 'fld_sub_markah' => 5]);
    }
    $id = ($this->tugasan)();
    ($this->sebagai)('penyelarasS1');

    $this->put("/tugasan/$id", ($this->borang)(['tugasan_title' => 'T1 baharu']))->assertSessionHas('success');
    $nama = fn ($sig) => DB::table('sig_subkriteria')->join('subkriteria', 'subkriteria.fld_sub_id', '=', 'sig_subkriteria.fld_sub_id')
        ->where('fld_sig_id', $sig)->pluck('fld_sub_nama')->all();
    expect($nama('S1'))->toBe(['T1 baharu'])->and($nama('S2'))->toBe(['T1']);

    $this->delete("/tugasan/$id")->assertSessionHas('success');
    expect($nama('S1'))->toBe([])->and($nama('S2'))->toBe(['T1']);
});

test('fail tugasan berbahaya ditolak', function (string $nama) {
    // Fail sebenar, kerana UploadedFile::fake() meneka jenis daripada nama sahaja
    file_put_contents($sementara = tempnam(sys_get_temp_dir(), 'ikom'), '<?php echo 1;');

    ($this->sebagai)('penyelarasS1')->post('/tugasan', ($this->borang)([
        'tugasan_file' => new UploadedFile($sementara, $nama, null, null, true),
    ]))->assertSessionHasErrors('tugasan_file');
    unlink($sementara);

    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with(['x.php', 'x.pdf', 'x.html']);

// --- Penghantaran pelajar ---

test('penghantaran kumpulan disimpan dengan nama fail rawak', function () {
    $id = ($this->tugasan)();

    ($this->hantar)('pelajarS1', $id, ['RAKANS1'])->assertSessionHas('success');

    $fail = penghantaran::pluck('fld_pgh_fail', 'fld_pel_nomat');
    expect($fail->keys()->sort()->values()->all())->toBe(['PELAJARS1', 'RAKANS1'])
        ->and($fail->unique())->toHaveCount(1)
        ->and($fail->first())->toMatch('/^[A-Za-z0-9]{20}_kerja\.pdf$/');
    Storage::disk('local')->assertExists('lampiran_penghantaran/' . $fail->first());
});

test('penghantaran tidak sah ditolak', function (string $siapa, array $ubah, array $ahli) {
    ($this->hantar)($siapa, ($this->tugasan)($ubah), $ahli)->assertSessionHas('error');

    expect(penghantaran::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'SIG lain'          => ['pelajarS2', [], []],
    'belum disiarkan'   => ['pelajarS1', ['is_published' => 0], []],
    'sesi lama'         => ['pelajarS1', ['fld_krs_id' => 1], []],
    'tarikh tamat'      => ['pelajarS1', ['fld_tgs_tarikh' => '2020-01-01'], []],
    'ahli dari SIG lain' => ['pelajarS1', [], ['PELAJARS2']],
]);

test('fail yang telah dihantar tidak boleh ditindih', function () {
    $id = ($this->tugasan)();
    ($this->hantar)('pelajarS1', $id)->assertSessionHas('success');
    $asal = penghantaran::first()->fld_pgh_fail;

    ($this->hantar)('pelajarS1', $id)->assertSessionHas('error');
    ($this->hantar)('rakanS1', $id, ['PELAJARS1'])->assertSessionHas('error');

    expect(penghantaran::pluck('fld_pgh_fail')->all())->toBe([$asal]);
});

test('hantar semula hanya untuk penghantaran sendiri yang belum disemak', function (string $siapa, array $rekod, array $ubah, int $baki) {
    $id = ($this->tugasan)($ubah);
    DB::table('penghantaran')->insert($rekod + ['fld_pgh_fail' => 'a.pdf', 'fld_pel_nomat' => 'PELAJARS1', 'fld_tgs_id' => $id]);
    Storage::disk('local')->put('lampiran_penghantaran/a.pdf', 'x');

    ($this->sebagai)($siapa)->delete("/tugasanPelajar/$id")->assertOk();

    expect(penghantaran::count())->toBe($baki)
        ->and(Storage::disk('local')->exists('lampiran_penghantaran/a.pdf'))->toBe($baki === 1);
})->with([
    'pemilik'       => ['pelajarS1', [], [], 0],
    'telah disemak' => ['pelajarS1', ['fld_pgh_markah' => 8], [], 1],
    'tarikh tamat'  => ['pelajarS1', [], ['fld_tgs_tarikh' => '2020-01-01'], 1],
    'bukan pemilik' => ['rakanS1', [], [], 1],
    'SIG lain'      => ['pelajarS2', [], [], 1],
]);

test('markah tanpa fail tidak memadam rekod pelajar lain', function () {
    $id = ($this->tugasan)();
    foreach (['PELAJARS1', 'RAKANS1'] as $nomat) {
        DB::table('penghantaran')->insert(['fld_pgh_fail' => '', 'fld_pel_nomat' => $nomat, 'fld_tgs_id' => $id, 'fld_pgh_markah' => 5]);
    }

    ($this->sebagai)('pelajarS1')->delete("/tugasanPelajar/$id");
    expect(penghantaran::count())->toBe(2);

    $this->get('/tugasanPelajar')->assertOk()->assertSee('Hantar Tugasan');
});

test('lampiran tugasan hanya untuk SIG berkenaan', function (string $siapa, array $ubah, int $status) {
    ($this->tugasan)($ubah + ['fld_tgs_file' => 'ikom_ujian.pdf']);
    // FailLampiran::papar membaca storage_path; tukar supaya fail sebenar tidak disentuh
    $this->app->useStoragePath($storan = sys_get_temp_dir() . '/ikom-ujian-' . uniqid());
    mkdir("$storan/app/private/lampiran_tugasan", 0777, true);
    mkdir("$storan/framework/views", 0777, true);
    file_put_contents("$storan/app/private/lampiran_tugasan/ikom_ujian.pdf", '%PDF-1.4');

    try {
        ($this->sebagai)($siapa)->get('/file/tugasan/ikom_ujian.pdf')->assertStatus($status);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($storan);
    }
})->with([
    ['pelajarS1', [], 200], ['penyelarasS1', ['is_published' => 0], 200],
    ['pelajarS1', ['is_published' => 0], 404], ['pelajarS2', [], 404], ['penyelarasS2', [], 404], ['admin', [], 404],
]);

// --- Markah ---

test('markah tugasan mesti 0 hingga 10', function (mixed $markah, ?int $disimpan) {
    $id = ($this->tugasan)();

    ($this->sebagai)('penyelarasS1')->post("/semakanTugasan/$id/saveMarks", ['marks' => ['PELAJARS1' => $markah]]);

    $rekod = penghantaran::first()?->fld_pgh_markah;
    expect($rekod === null ? null : (int) $rekod)->toBe($disimpan);
})->with([[8, 8], [11, null], [-1, null], ['abc', null], [[1], null]]);

test('markah penilaian dihadkan kepada markah penuh rubrik', function () {
    $krit = ($this->kriteria)();
    $sub  = subkriteria::create(['fld_sub_nama' => 'Projek'])->fld_sub_id;
    $desc = DB::table('subkriteria_desc')->insertGetId(['fld_sub_id' => $sub, 'fld_desc_text' => 'x', 'fld_desc_markah' => 5], 'fld_desc_id');
    DB::table('sig_subkriteria')->insert(['fld_sig_id' => 'S1', 'fld_krit_id' => $krit, 'fld_sub_id' => $sub, 'fld_sub_markah' => 20]);
    $simpan = fn (mixed $m) => ($this->sebagai)('penyelarasS1')
        ->postJson('/penilaian/simpan/PELAJARS1', ['marks' => [['krit_id' => $krit, 'desc_id' => $desc, 'markah' => $m]], 'komen' => null]);

    $simpan(9999)->assertOk()->assertJson(['overallScore' => 20]);
    $simpan(-5)->assertStatus(422);
    $simpan([1])->assertStatus(422);
    ($this->sebagai)('penyelarasS2')->postJson('/penilaian/simpan/PELAJARS1', ['marks' => []])->assertNotFound();
});

test('rubrik tidak boleh melebihi markah penuh kriteria', function (array $markah, string $mesej, int $jumlah) {
    $krit = ($this->kriteria)('20');
    $sub  = array_map(fn ($n) => subkriteria::create(['fld_sub_nama' => "Sub $n"])->fld_sub_id, [1, 2]);

    ($this->sebagai)('penyelarasS1')->post('/subkriteria/store', [
        'active_krit_ids' => [$krit], 'krit_id' => [$krit, $krit], 'sub_id' => $sub, 'markah' => $markah,
    ])->assertSessionHas($mesej);

    expect(DB::table('sig_subkriteria')->count())->toBe($jumlah);
})->with([[[10, 10], 'success', 2], [[15, 15], 'error', 0], [[-5, 10], 'error', 0], [['x', 1], 'error', 0]]);

test('pelajar hanya melihat markah sesi aktif', function () {
    DB::table('sig')->where('fld_sig_id', 'S1')->update(['fld_publish_status' => 2]);
    DB::table('keputusan')->insert([
        'fld_pel_nomat' => 'PELAJARS1', 'fld_total_markah' => 77.77, 'fld_nilai_gred' => 'A-', 'fld_nilai_komen' => 'Komen lama',
        'fld_sig_id' => 'S1', 'fld_krs_id' => 1,
    ]);

    ($this->sebagai)('pelajarS1')->get('/semakanmarkah')->assertOk()->assertDontSee('77.77')->assertDontSee('Komen lama');
});

test('status terbitan markah mesti sah', function () {
    ($this->sebagai)('penyelarasS1')->postJson('/penilaian/publish', ['status' => 9])->assertStatus(422);
    $this->postJson('/penilaian/publish', ['status' => 1])->assertJson(['success' => true]);
});

// --- Pentadbir ---

test('hanya penyelaras sah boleh dilantik dan satu sahaja bagi setiap SIG', function () {
    DB::table('sig')->insert(['fld_sig_id' => 'S3', 'fld_sig_nama' => 'SIG 3']);
    $lantik = fn (string $siapa, string $sig) => ($this->sebagai)('admin')
        ->post('/penyelarasSigRegistration/store', ['id' => $this->pengguna[$siapa]->fld_user_id, 'sig_id' => $sig])->json('success');
    $baharu = DB::table('pengguna')->insertGetId([
        'fld_user_nama' => 'Baharu', 'fld_user_email' => 'baharu@example.test', 'fld_user_pass' => 'x', 'fld_user_role' => 2,
    ], 'fld_user_id');
    $this->pengguna['baharu'] = pengguna::find($baharu);

    expect($lantik('pelajarS1', 'S3'))->toBeFalse()      // bukan penyelaras
        ->and($lantik('penyelarasS1', 'S3'))->toBeFalse() // sudah memegang SIG lain
        ->and($lantik('baharu', 'S1'))->toBeFalse()       // SIG sudah ada penyelaras
        ->and($lantik('baharu', 'TIADA'))->toBeFalse()
        ->and($lantik('baharu', 'S3'))->toBeTrue();
});

test('nombor matrik bukan teks tidak menyebabkan ralat', function () {
    ($this->sebagai)('penyelarasS1')->postJson('/registration/fetch-student', ['matric_number' => ['a']])->assertOk()->assertJson(['success' => false]);
    $this->postJson('/registration/individual', ['matric_number' => ['a']])->assertOk()->assertJson(['success' => false]);
});

// --- Log masuk dan kata laluan ---

test('log masuk berfungsi dan mesej kegagalan sama', function () {
    DB::table('pengguna')->where('fld_user_email', 'admin@example.test')->update(['fld_user_pass' => Hash::make('Rahsia123')]);
    $cuba = fn ($emel, $kata) => $this->post('/login', ['email' => $emel, 'password' => $kata]);

    $salah = $cuba('admin@example.test', 'salah')->getSession()->get('errors')->first();
    $tiada = $cuba('tiada@example.test', "salah\0")->getSession()->get('errors')->first();
    expect($salah)->toBe($tiada);
    $this->assertGuest();

    $cuba('admin@example.test', 'Rahsia123')->assertRedirect('/dashboard');
    $this->assertAuthenticated();
});

test('cubaan log masuk dihadkan', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'x']);
    }

    expect($this->post('/login', ['email' => 'A@example.test', 'password' => 'x'])->getSession()->get('errors')->first())
        ->toContain('Terlalu banyak cubaan');
    $this->post('/login', ['email' => ['a'], 'password' => ['x']])->assertSessionHasErrors();
});

test('lupa kata laluan tidak mendedahkan e-mel berdaftar', function () {
    Mail::fake();
    $mesej = fn ($emel) => $this->post('/forgot-password', ['email' => $emel])->getSession()->get('success');

    expect($mesej('admin@example.test'))->toBe($mesej('tiada@example.test'))->not->toBeNull();
    $this->app->terminate();
    expect(DB::table('password_resets')->pluck('email')->all())->toBe(['admin@example.test']);
});

test('token kata laluan hanya sah sekali dan dalam masa 60 minit', function () {
    $token = fn (int $minit) => DB::table('password_resets')->updateOrInsert(['email' => 'admin@example.test'], [
        'token' => Hash::make('token'), 'created_at' => now()->subMinutes($minit),
    ]);
    $tukar = fn (string $kata, string $token = 'token') => $this->post('/reset-password', [
        'email' => 'admin@example.test', 'token' => $token, 'password' => $kata, 'password_confirmation' => $kata,
    ]);
    $this->withoutMiddleware(Illuminate\Routing\Middleware\ThrottleRequests::class);

    $token(61);
    $tukar('Baharu123')->assertSessionHas('error');
    $token(1);
    $tukar('pendek1')->assertSessionHasErrors('password');
    $tukar('Baharu123', 'salah')->assertSessionHas('error');
    $tukar('Baharu123')->assertRedirect('/login');
    $tukar('Lagi12345')->assertSessionHas('error');

    expect(Hash::check('Baharu123', pengguna::where('fld_user_email', 'admin@example.test')->value('fld_user_pass')))->toBeTrue();
});

// --- Respons ---

test('halaman mempunyai pengepala keselamatan', function () {
    $this->get('/login')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy');
    expect(($this->sebagai)('admin')->get('/dashboard')->assertOk()->headers->get('Cache-Control'))->toContain('no-store');
});

test('teks dalam laporan Excel tidak dijalankan sebagai formula atau HTML', function (string $teks, string $jangka) {
    expect(Excel::sel($teks))->toBe($jangka);
})->with([
    ['=HYPERLINK("x")', '&#039;=HYPERLINK(&quot;x&quot;)'], ['+60123', '&#039;+60123'], ['-', '-'], ['<b>Ali</b>', '&lt;b&gt;Ali&lt;/b&gt;'],
]);

test('laporan Excel boleh dimuat turun', function (string $laluan) {
    $respons = ($this->sebagai)('penyelarasS1')->get($laluan)->assertOk();
    expect($respons->streamedContent())->toContain('Inovasi Digital 2026/2027')->toContain('PELAJARS1');
})->with(['/penilaian/export', '/kehadiran/export']);

test('mengaktifkan sesi lain menyembunyikan semula markah', function (int $sesi, int $status) {
    DB::table('sig')->update(['fld_publish_status' => 1]);
    ($this->sebagai)('admin')->patch("/sesiKursus/$sesi/aktif")->assertRedirect();

    expect(DB::table('sig')->where('fld_sig_id', 'S1')->value('fld_publish_status'))->toEqual($status);
})->with(['sesi lain' => [1, 0], 'sesi yang sama' => [2, 1]]);

test('tajuk tugasan mesti unik dalam SIG dan sesi', function (string $tajuk, int $tambahan) {
    ($this->tugasan)(['fld_tgs_nama' => 'Laporan Akhir']);
    $asal = DB::table('tugasan')->count();
    ($this->sebagai)('penyelarasS1')->post('/tugasan', ($this->borang)(['tugasan_title' => $tajuk]));

    expect(DB::table('tugasan')->count() - $asal)->toBe($tambahan);
})->with(['sama' => ['laporan akhir', 0], 'kehadiran' => ['Kehadiran', 0], 'baharu' => ['Laporan Baharu', 1]]);

test('halaman tidak gagal bagi akaun yang belum lengkap', function () {
    DB::table('penyelarassig')->delete();
    ($this->sebagai)('penyelarasS1')->get('/penilaian')->assertOk();
    ($this->sebagai)('admin')->postJson('/penyelarasSigRegistration/store', ['id' => $this->pengguna['penyelarasS1']->fld_user_id, 'sig_id' => ['S1']])->assertStatus(422);
});

test('papan pemuka pelajar hanya memaparkan tugasan sesi aktif yang disiarkan', function () {
    DB::table('tugasan')->insert(array_map(fn ($t) => $t + [
        'fld_sig_id' => 'S1', 'fld_tgs_desc' => 'x', 'fld_tgs_tarikh' => now()->addDay()->toDateString(),
        'fld_tgs_jenis' => 'Individu', 'fld_tgs_status' => 'Aktif',
    ], [
        ['fld_tgs_nama' => 'TugasanTerbuka', 'fld_krs_id' => 2, 'is_published' => 1],
        ['fld_tgs_nama' => 'TugasanDraf', 'fld_krs_id' => 2, 'is_published' => 0],
        ['fld_tgs_nama' => 'TugasanLama', 'fld_krs_id' => 1, 'is_published' => 1],
    ]));

    ($this->sebagai)('pelajarS1')->get('/dashboard')->assertOk()
        ->assertSee('TugasanTerbuka')->assertDontSee('TugasanDraf')->assertDontSee('TugasanLama');
});

test('markah yang dikosongkan dibuang tanpa memadam fail', function () {
    $id = ($this->tugasan)();
    DB::table('penghantaran')->insert(['fld_pgh_fail' => 'a.pdf', 'fld_pel_nomat' => 'PELAJARS1', 'fld_tgs_id' => $id, 'fld_pgh_markah' => 9]);
    ($this->sebagai)('penyelarasS1')->post("/semakanTugasan/$id/saveMarks", ['marks' => ['PELAJARS1' => '']]);

    $rekod = penghantaran::where('fld_tgs_id', $id)->first();
    expect($rekod->fld_pgh_markah)->toBeNull()->and($rekod->fld_pgh_fail)->toBe('a.pdf');
});

test('markah tugasan dikira walaupun ejaan huruf besar rubrik berbeza', function () {
    $id  = ($this->tugasan)(['fld_tgs_nama' => 'Laporan Akhir']);
    $sub = subkriteria::create(['fld_sub_nama' => 'laporan akhir'])->fld_sub_id;
    DB::table('sig_subkriteria')->insert(['fld_sig_id' => 'S1', 'fld_krit_id' => ($this->kriteria)(), 'fld_sub_id' => $sub, 'fld_sub_markah' => 20]);
    DB::table('penghantaran')->insert(['fld_pgh_fail' => 'a.pdf', 'fld_pel_nomat' => 'PELAJARS1', 'fld_tgs_id' => $id, 'fld_pgh_markah' => 10]);

    ($this->sebagai)('penyelarasS1')->postJson('/penilaian/simpan/PELAJARS1', ['marks' => []])->assertOk()->assertJson(['overallScore' => 20]);
});
