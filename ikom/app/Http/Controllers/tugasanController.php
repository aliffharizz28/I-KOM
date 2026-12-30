<?php

namespace App\Http\Controllers;

use App\Mail\NewAssignmentMail;
use App\Models\kursus;
use App\Models\pelajar;
use App\Models\PendaftaranPelajar;
use App\Models\penyelarassig;
use App\Models\SigSubkriteria;
use App\Models\subkriteria;
use App\Models\tugasan;
use App\Support\FailLampiran;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class tugasanController extends Controller
{
    private const PERATURAN = [
        'tugasan_title' => 'required|string|max:255',
        'tugasan_desc'  => 'required|string|max:10000',
        'due_date'      => 'required|date_format:Y-m-d',
        'tugasan_jenis' => 'required|in:Individu,Berkumpulan',
        'tugasan_file'  => 'nullable|file|mimes:pdf,doc,docx,zip,jpeg,png,jpg|extensions:pdf,doc,docx,zip,jpeg,png,jpg|max:5120',
    ];

    public function index()
    {
        $userId     = Auth::user()->fld_user_id;
        $penyelaras = penyelarassig::where('fld_user_id', $userId)->first();
        $sesiAktif  = kursus::getActive();
        $tugasans   = collect();

        if ($penyelaras && $sesiAktif) {
            // Auto-deactivate past-due tugasan for this SIG & session
            tugasan::where('fld_sig_id', $penyelaras->fld_sig_id)
                   ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                   ->where('fld_tgs_status', 'Aktif')
                   ->whereDate('fld_tgs_tarikh', '<', Carbon::today())
                   ->update(['fld_tgs_status' => 'Tidak Aktif']);

            $tugasans = tugasan::withCount('penghantaran')
                               ->where('fld_sig_id', $penyelaras->fld_sig_id)
                               ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                               ->get();
        }

        return view('tugasan', compact('tugasans', 'sesiAktif'));
    }

    public function store(Request $request)
    {
        $request->validate(self::PERATURAN);

        $penyelaras = penyelarassig::where('fld_user_id', Auth::id())->first();
        $sesiAktif  = kursus::getActive();

        if (!$penyelaras) {
            return back()->with('error', 'Akaun anda tidak dikaitkan dengan mana-mana SIG.');
        }

        if (!$sesiAktif) {
            return back()->with('error', 'Tiada sesi kursus aktif. Sila hubungi Penyelaras Kursus.');
        }

        $tugasan = new tugasan();
        $tugasan->fld_sig_id   = $penyelaras->fld_sig_id;
        $tugasan->fld_krs_id   = $sesiAktif->fld_krs_id;
        $tugasan->is_published = 0;

        if ($ralat = $this->ralatTajuk($tugasan, $request->tugasan_title)) {
            return back()->withInput()->with('error', $ralat);
        }

        $lampiran = null;
        try {
            $lampiran = $this->simpanLampiran($request);
            DB::transaction(function () use ($request, $tugasan, $lampiran) {
                $this->isi($tugasan, $request, $lampiran)->save();
                $this->pastikanSubkriteria($tugasan->fld_tgs_nama);
            });
        } catch (\Exception $e) {
            FailLampiran::padam($lampiran, 'lampiran_tugasan');
            Log::error('Tugasan Store Error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Gagal menyimpan tugasan. Sila cuba lagi.');
        }

        return redirect()->route('tugasan')->with('success', 'Tugasan berjaya ditambah (Status: Disembunyikan).');
    }

    public function togglePublish(Request $request, $id)
    {
        $tugasan = $this->tugasanSendiri($id);

        $tugasan->is_published = !$tugasan->is_published;
        $tugasan->save();

        if (!$tugasan->is_published) {
            return back()->with('success', 'Tugasan telah disembunyikan daripada pelajar.');
        }

        $this->pastikanSubkriteria($tugasan->fld_tgs_nama);

        // Mailer "log" tidak menghantar e-mel sebenar, jadi jangan laporkan bahawa e-mel telah dihantar
        if (config('mail.default') === 'log') {
            return back()->with('success', 'Tugasan telah disiarkan.');
        }

        // Notify only students enrolled in this session for this SIG
        $pelajars = pelajar::with('pengguna')
            ->whereIn('fld_pel_nomat', PendaftaranPelajar::where('fld_sig_id', $tugasan->fld_sig_id)
                ->where('fld_krs_id', $tugasan->fld_krs_id)
                ->pluck('fld_pel_nomat'))
            ->get();

        $sent   = 0;
        $failed = 0;

        //hantar emel ke pelajar
        foreach ($pelajars as $pel) {
            if (empty($pel->pengguna?->fld_user_email)) {
                continue;
            }
            try {
                Mail::to($pel->pengguna->fld_user_email)->send(new NewAssignmentMail($tugasan));
                $sent++;
            } catch (\Exception $e) {
                Log::error('[togglePublish] Gagal menghantar e-mel kepada ' . $pel->fld_pel_nomat . ': ' . $e->getMessage());
                $failed++;
            }
        }

        $msg = "Tugasan telah disiarkan. Emel dihantar: {$sent}";
        if ($failed > 0) {
            $msg .= ", Gagal: {$failed} (semak log)";
        }
        return back()->with('success', $msg);
    }

    public function update(Request $request, $id)
    {
        $request->validate(self::PERATURAN);

        $tugasan      = $this->tugasanSendiri($id);
        $namaLama     = $tugasan->fld_tgs_nama;
        $lampiranLama = $tugasan->fld_tgs_file;

        if ($namaLama !== $request->tugasan_title && $ralat = $this->ralatTajuk($tugasan, $request->tugasan_title)) {
            return back()->withInput()->with('error', $ralat);
        }

        $lampiran = null;
        try {
            $lampiran = $this->simpanLampiran($request);
            DB::transaction(function () use ($request, $tugasan, $namaLama, $lampiran) {
                $this->isi($tugasan, $request, $lampiran)->save();

                // Sync with subkriteria table if title changed
                $namaLama === $tugasan->fld_tgs_nama
                    ? $this->pastikanSubkriteria($namaLama)
                    : $this->tukarNamaSubkriteria($namaLama, $tugasan);
            });
        } catch (\Exception $e) {
            FailLampiran::padam($lampiran, 'lampiran_tugasan');
            Log::error('Tugasan Update Error: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Gagal mengemaskini tugasan. Sila cuba lagi.');
        }

        if ($lampiran) {
            FailLampiran::padam($lampiranLama, 'lampiran_tugasan');
        }

        return redirect()->route('tugasan')->with('success', 'Tugasan berjaya dikemaskini!');
    }

    public function destroy($id)
    {
        $tugasan = $this->tugasanSendiri($id);
        $fail    = $tugasan->penghantaran()->pluck('fld_pgh_fail')->filter()->unique();

        try {
            DB::transaction(function () use ($tugasan) {
                $sub = subkriteria::where('fld_sub_nama', $tugasan->fld_tgs_nama)->first();

                if ($sub && !$this->dikongsi($sub, $tugasan)) {
                    $sub->delete();
                } elseif ($sub && $this->hanyaUntukTugasan($sub, $tugasan)) {
                    // SIG lain masih menggunakan subkriteria ini: buang peruntukan SIG sendiri sahaja
                    SigSubkriteria::where('fld_sig_id', $tugasan->fld_sig_id)->where('fld_sub_id', $sub->fld_sub_id)->delete();
                }

                $tugasan->delete();
            });
        } catch (\Exception $e) {
            Log::error('Tugasan Delete Error: ' . $e->getMessage());
            return back()->with('error', 'Gagal memadam tugasan. Sila cuba lagi.');
        }

        // Rekod penghantaran dipadam bersama tugasan, jadi failnya tidak lagi boleh dicapai sesiapa
        FailLampiran::padam($tugasan->fld_tgs_file, 'lampiran_tugasan');
        $fail->each(fn ($nama) => FailLampiran::padam($nama, 'lampiran_penghantaran'));

        return redirect()->route('tugasan')->with('success', 'Tugasan berjaya dipadam!');
    }

    // Tugasan mesti milik SIG penyelaras ini dan sesi kursus yang aktif
    private function tugasanSendiri($id): tugasan
    {
        $penyelaras = penyelarassig::where('fld_user_id', Auth::id())->first();
        $sesiAktif  = kursus::getActive();
        abort_unless($penyelaras?->fld_sig_id && $sesiAktif, 404);

        return tugasan::where('fld_sig_id', $penyelaras->fld_sig_id)
            ->where('fld_krs_id', $sesiAktif->fld_krs_id)
            ->findOrFail($id);
    }

    // Markah tugasan dipadankan dengan rubrik melalui tajuk, jadi tajuk mesti unik dalam SIG dan sesi ini
    private function ralatTajuk(tugasan $tugasan, string $tajuk): ?string
    {
        $kunci = tugasan::kunciNama($tajuk);
        if ($kunci === 'kehadiran') {
            return 'Tajuk "Kehadiran" dikhaskan untuk markah kehadiran. Sila guna tajuk lain.';
        }

        $lain = tugasan::where('fld_sig_id', $tugasan->fld_sig_id)
            ->where('fld_krs_id', $tugasan->fld_krs_id)
            ->when($tugasan->exists, fn ($q) => $q->where('fld_tgs_id', '!=', $tugasan->fld_tgs_id))
            ->pluck('fld_tgs_nama');

        return $lain->contains(fn ($nama) => tugasan::kunciNama($nama) === $kunci)
            ? 'Tugasan dengan tajuk ini sudah wujud. Sila guna tajuk lain.'
            : null;
    }

    private function simpanLampiran(Request $request): ?string
    {
        return $request->hasFile('tugasan_file')
            ? FailLampiran::simpan($request->file('tugasan_file'), 'lampiran_tugasan')
            : null;
    }

    private function isi(tugasan $tugasan, Request $request, ?string $lampiran): tugasan
    {
        $tugasan->fld_tgs_nama   = $request->tugasan_title;
        $tugasan->fld_tgs_desc   = $request->tugasan_desc;
        $tugasan->fld_tgs_tarikh = $request->due_date;
        $tugasan->fld_tgs_jenis  = $request->tugasan_jenis;
        $tugasan->fld_tgs_status = Carbon::parse($request->due_date)->lt(Carbon::today()) ? 'Tidak Aktif' : 'Aktif';
        if ($lampiran) {
            $tugasan->fld_tgs_file = $lampiran;
        }

        return $tugasan;
    }

    // --- Subkriteria: senarainya dikongsi oleh semua SIG, jadi satu SIG tidak boleh mengubah rubrik SIG lain ---

    private function pastikanSubkriteria(string $nama): void
    {
        subkriteria::firstOrCreate(['fld_sub_nama' => $nama]);
    }

    private function adaKandunganSendiri(subkriteria $sub): bool
    {
        return strtolower(trim($sub->fld_sub_nama)) === 'kehadiran' || $sub->descriptions()->exists();
    }

    private function dikongsi(subkriteria $sub, tugasan $tugasan): bool
    {
        return $this->adaKandunganSendiri($sub)
            || SigSubkriteria::where('fld_sub_id', $sub->fld_sub_id)->where('fld_sig_id', '!=', $tugasan->fld_sig_id)->exists()
            || tugasan::where('fld_tgs_nama', $sub->fld_sub_nama)->where('fld_tgs_id', '!=', $tugasan->fld_tgs_id)->exists();
    }

    // Benar jika peruntukan SIG ini bagi $sub wujud semata-mata kerana $tugasan
    private function hanyaUntukTugasan(subkriteria $sub, tugasan $tugasan): bool
    {
        return !$this->adaKandunganSendiri($sub)
            && !tugasan::where('fld_tgs_nama', $sub->fld_sub_nama)
                ->where('fld_sig_id', $tugasan->fld_sig_id)
                ->where('fld_tgs_id', '!=', $tugasan->fld_tgs_id)
                ->exists();
    }

    private function tukarNamaSubkriteria(string $namaLama, tugasan $tugasan): void
    {
        $lama = subkriteria::where('fld_sub_nama', $namaLama)->first();
        if (!$lama) {
            $this->pastikanSubkriteria($tugasan->fld_tgs_nama);
            return;
        }

        $baharu = subkriteria::where('fld_sub_nama', $tugasan->fld_tgs_nama)
            ->where('fld_sub_id', '!=', $lama->fld_sub_id)
            ->first();

        if (!$baharu && !$this->dikongsi($lama, $tugasan)) {
            $lama->update(['fld_sub_nama' => $tugasan->fld_tgs_nama]);
            return;
        }

        $baharu ??= subkriteria::create(['fld_sub_nama' => $tugasan->fld_tgs_nama]);
        if (!$this->hanyaUntukTugasan($lama, $tugasan)) {
            return;
        }

        // Pindahkan markah yang telah diperuntukkan oleh SIG ini kepada nama baharu
        $peruntukan = SigSubkriteria::where('fld_sig_id', $tugasan->fld_sig_id);
        $sediaAda   = (clone $peruntukan)->where('fld_sub_id', $baharu->fld_sub_id)->pluck('fld_krit_id');
        $peruntukan->where('fld_sub_id', $lama->fld_sub_id)
            ->whereNotIn('fld_krit_id', $sediaAda)
            ->update(['fld_sub_id' => $baharu->fld_sub_id]);
    }
}
