<?php

namespace App\Http\Controllers;

use App\Models\kursus;
use App\Models\pelajar;
use App\Models\PendaftaranPelajar;
use App\Models\penghantaran;
use App\Models\tugasan;
use App\Support\FailLampiran;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class tugasanPelajarController extends Controller
{
    public function index()
    {
        // Dapatkan rekod pelajar current user
        $pelajar = pelajar::where('fld_user_id', Auth::id())->first();

        if (!$pelajar) {
            return redirect()->route('dashboard')->with('error', 'Rekod pelajar tidak dijumpai.');
        }

        $sesiAktif = kursus::getActive();
        if (!$sesiAktif) {
            return redirect()->route('dashboard')->with('error', 'Tiada sesi kursus aktif.');
        }

        $pendaftaran = $this->pendaftaran($pelajar);

        if (!$pendaftaran) {
            return redirect()->route('dashboard')->with('error', 'Anda belum didaftarkan ke mana-mana SIG untuk sesi ini.');
        }

        // Ambil tugasan bagi SIG pelajar tersebut
        $tugasans = $this->tugasanDisiarkan($pendaftaran)
            ->with('penghantaran')
            ->orderBy('fld_tgs_tarikh', 'desc')
            ->get();

        $rakanSigsNomat = PendaftaranPelajar::where('fld_sig_id', $pendaftaran->fld_sig_id)
            ->where('fld_krs_id', $sesiAktif->fld_krs_id)
            ->where('fld_pel_nomat', '!=', $pelajar->fld_pel_nomat)
            ->pluck('fld_pel_nomat');

        $rakanSigs = pelajar::with('pengguna')
            ->whereIn('fld_pel_nomat', $rakanSigsNomat)
            ->get();

        return view('tugasanPelajar', compact('tugasans', 'rakanSigs', 'pelajar'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'tugasan_id' => 'required|integer',
            'tugasan_file' => 'required|file|mimes:pdf,doc,docx,zip,rar|extensions:pdf,doc,docx,zip,rar|max:51200',
            'group_members' => 'nullable|array|max:50',
            'group_members.*' => 'required|string|max:50',
        ]);

        $pelajar     = pelajar::where('fld_user_id', Auth::id())->first();
        $pendaftaran = $pelajar ? $this->pendaftaran($pelajar) : null;

        if (!$pendaftaran) {
            return back()->with('error', 'Anda belum didaftarkan ke mana-mana SIG untuk sesi ini.');
        }

        $fail = null;
        try {
            $ralat = DB::transaction(function () use ($request, $pelajar, $pendaftaran, &$fail) {
                // Kunci tugasan supaya dua kumpulan tidak boleh menandakan ahli yang sama serentak
                $tugasan = $this->tugasanDisiarkan($pendaftaran)->lockForUpdate()->find($request->tugasan_id);

                if (!$tugasan) {
                    return 'Tugasan tidak dijumpai.';
                }
                if (!$tugasan->masihDibuka()) {
                    return 'Tarikh tutup tugasan ini telah tamat. Penghantaran tidak lagi diterima.';
                }

                $ahli = $tugasan->fld_tgs_jenis === 'Berkumpulan'
                    ? $this->ahliKumpulan($request->input('group_members') ?? [], $pelajar, $pendaftaran)
                    : [];
                if ($ahli === null) {
                    return 'Ahli kumpulan mestilah pelajar SIG anda untuk sesi ini.';
                }

                $telahHantar = penghantaran::where('fld_tgs_id', $tugasan->fld_tgs_id)
                    ->whereIn('fld_pel_nomat', [$pelajar->fld_pel_nomat, ...$ahli])
                    ->where('fld_pgh_fail', '!=', '')
                    ->pluck('fld_pel_nomat');

                if ($telahHantar->contains($pelajar->fld_pel_nomat)) {
                    return 'Anda telah menghantar tugasan ini. Gunakan butang Hantar Semula untuk menggantikan fail.';
                }
                if ($nomat = $telahHantar->first()) {
                    return "Pelajar dengan no matrik $nomat telah pun berada dalam kumpulan lain atau telah menghantar tugasan ini. Sila buang pelajar tersebut daripada senarai ahli.";
                }

                $fail = FailLampiran::simpan($request->file('tugasan_file'), 'lampiran_penghantaran');

                // Satu rekod bagi setiap ahli (fail yang sama)
                foreach ([$pelajar->fld_pel_nomat, ...$ahli] as $nomat) {
                    $penghantaran = penghantaran::firstOrNew([
                        'fld_tgs_id' => $tugasan->fld_tgs_id,
                        'fld_pel_nomat' => $nomat,
                    ]);
                    $penghantaran->fld_pgh_fail = $fail;
                    $penghantaran->save();
                }

                return null;
            });
        } catch (\Exception $e) {
            FailLampiran::padam($fail, 'lampiran_penghantaran');
            Log::error('Ralat penghantaran tugasan: ' . $e->getMessage());
            $ralat = 'Tugasan gagal dihantar. Sila cuba lagi.';
        }

        return $ralat
            ? back()->with('error', $ralat)
            : redirect()->route('tugasanPelajar')->with('success', 'Tugasan berjaya dihantar!');
    }

    public function destroySubmission(Request $request, $id)
    {
        $pelajar     = pelajar::where('fld_user_id', Auth::id())->first();
        $pendaftaran = $pelajar ? $this->pendaftaran($pelajar) : null;

        if (!$pendaftaran) {
            return response()->json(['success' => false, 'message' => 'Rekod pelajar tidak dijumpai.']);
        }

        $fail  = null;
        $ralat = DB::transaction(function () use ($id, $pelajar, $pendaftaran, &$fail) {
            $tugasan = $this->tugasanDisiarkan($pendaftaran)->lockForUpdate()->find($id);
            if (!$tugasan) {
                return 'Tugasan tidak dijumpai.';
            }

            $namaFail = penghantaran::where('fld_tgs_id', $tugasan->fld_tgs_id)
                ->where('fld_pel_nomat', $pelajar->fld_pel_nomat)
                ->value('fld_pgh_fail');
            if (!$namaFail) {
                return null; // Tiada fail lama, boleh teruskan
            }
            if (!$tugasan->masihDibuka()) {
                return 'Tarikh tutup tugasan ini telah tamat. Penghantaran tidak boleh diubah.';
            }

            // Semua ahli kumpulan berkongsi fail yang sama
            $kumpulan = penghantaran::where('fld_tgs_id', $tugasan->fld_tgs_id)->where('fld_pgh_fail', $namaFail);
            if ((clone $kumpulan)->whereNotNull('fld_pgh_markah')->exists()) {
                return 'Tugasan ini telah disemak dan tidak boleh dihantar semula. Sila hubungi Penyelaras SIG.';
            }

            $kumpulan->delete();
            $fail = $namaFail;

            return null;
        });

        if ($ralat) {
            return response()->json(['success' => false, 'message' => $ralat]);
        }

        FailLampiran::padam($fail, 'lampiran_penghantaran');

        return response()->json(['success' => true, 'message' => 'Penghantaran lama berjaya dipadam.']);
    }

    // Pendaftaran pelajar dalam sesi aktif; menentukan SIG dan tugasan yang boleh dicapai
    private function pendaftaran(pelajar $pelajar): ?PendaftaranPelajar
    {
        $sesiAktif = kursus::getActive();

        return $sesiAktif
            ? PendaftaranPelajar::where('fld_pel_nomat', $pelajar->fld_pel_nomat)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->first()
            : null;
    }

    private function tugasanDisiarkan(PendaftaranPelajar $pendaftaran)
    {
        return tugasan::where('fld_sig_id', $pendaftaran->fld_sig_id)
            ->where('fld_krs_id', $pendaftaran->fld_krs_id)
            ->where('is_published', 1);
    }

    // Nombor matrik ahli (tanpa penghantar), atau null jika ada yang bukan pelajar SIG dan sesi yang sama
    private function ahliKumpulan(array $pilihan, pelajar $pelajar, PendaftaranPelajar $pendaftaran): ?array
    {
        $kunci   = fn ($nomat) => strtoupper(trim($nomat));
        $pilihan = collect($pilihan)->map($kunci)->unique()->reject(fn ($n) => $n === $kunci($pelajar->fld_pel_nomat));

        $berdaftar = PendaftaranPelajar::where('fld_sig_id', $pendaftaran->fld_sig_id)
            ->where('fld_krs_id', $pendaftaran->fld_krs_id)
            ->pluck('fld_pel_nomat')
            ->keyBy($kunci);

        return $pilihan->every(fn ($n) => $berdaftar->has($n))
            ? $pilihan->map(fn ($n) => $berdaftar[$n])->values()->all()
            : null;
    }
}
