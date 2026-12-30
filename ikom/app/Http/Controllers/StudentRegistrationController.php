<?php

namespace App\Http\Controllers;

use App\Models\pelajar;
use App\Models\penyelarassig;
use App\Models\PendaftaranPelajar;
use App\Models\kursus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class StudentRegistrationController extends Controller
{
    /**
     * Resolve the active session, returning null if none is active.
     */
    private function getActiveSesi(): ?kursus
    {
        return kursus::getActive();
    }

    private function nomatDiminta(Request $request): string
    {
        $matric = $request->input('matric_number');

        return is_scalar($matric) ? trim((string) $matric) : '';
    }

    /**
     * Display the registration page with student list for this session.
     */
    public function index()
    {
        $penyelaras = penyelarassig::where('fld_user_id', Auth::id())->first();
        $sesiAktif  = $this->getActiveSesi();
        $registeredStudents = collect();

        if ($penyelaras && $penyelaras->fld_sig_id && $sesiAktif) {
            // Load students enrolled in THIS session for THIS SIG
            $registeredStudents = PendaftaranPelajar::with('pelajar.pengguna')
                ->where('fld_sig_id', $penyelaras->fld_sig_id)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->get()
                ->map(fn($d) => $d->pelajar)
                ->filter();
        }

        return view('studentRegistration', compact('registeredStudents', 'sesiAktif'));
    }

    /**
     * Fetch individual student info for the read-only preview form.
     */
    public function fetchStudent(Request $request)
    {
        $matric  = $this->nomatDiminta($request);
        $pelajar = pelajar::with('pengguna')->where('fld_pel_nomat', $matric)->first();

        if ($pelajar) {
            $picUrl = asset('pic/' . $pelajar->fld_pel_nomat . '.jpg');

            return response()->json([
                'success' => true,
                'data'    => [
                    'matric_number' => $pelajar->fld_pel_nomat,
                    'name'          => $pelajar->pengguna?->fld_user_nama ?? 'No Name',
                    'email'         => $pelajar->pengguna?->fld_user_email ?? '',
                    'program'       => $pelajar->fld_pel_jurusan,
                    'year'          => $pelajar->fld_pel_tahun,
                    'pic'           => $picUrl,
                ]
            ]);
        }

        return response()->json(['success' => false, 'message' => 'Pelajar tidak ditemui dalam sistem.']);
    }

    /**
     * Enroll an individual student into the active session for this SIG.
     */
    public function registerIndividual(Request $request)
    {
        $pelajar = pelajar::where('fld_pel_nomat', $this->nomatDiminta($request))->first();

        if (!$pelajar) {
            return response()->json(['success' => false, 'message' => 'Pelajar tidak ditemui']);
        }
        $matric = $pelajar->fld_pel_nomat; // Ejaan sebenar dalam pangkalan data

        $sesiAktif = $this->getActiveSesi();
        if (!$sesiAktif) {
            return response()->json(['success' => false, 'message' => 'Tiada sesi kursus aktif. Sila hubungi Penyelaras Kursus.']);
        }

        $penyelaras = penyelarassig::where('fld_user_id', Auth::id())->first();
        if (!$penyelaras || !$penyelaras->fld_sig_id) {
            return response()->json(['success' => false, 'message' => 'Akaun anda tidak dikaitkan dengan mana-mana SIG.']);
        }

        // Check if already enrolled in this session
        $alreadyEnrolled = PendaftaranPelajar::where('fld_pel_nomat', $matric)
            ->where('fld_krs_id', $sesiAktif->fld_krs_id)
            ->exists();

        if ($alreadyEnrolled) {
            return response()->json(['success' => false, 'message' => 'Pelajar sudah didaftarkan untuk sesi ini.']);
        }

        // firstOrCreate: klik berganda atau dua penyelaras serentak tidak menyebabkan ralat
        $daftar = PendaftaranPelajar::firstOrCreate(
            ['fld_pel_nomat' => $matric, 'fld_krs_id' => $sesiAktif->fld_krs_id],
            ['fld_sig_id' => $penyelaras->fld_sig_id]
        );
        if (!$daftar->wasRecentlyCreated) {
            return response()->json(['success' => false, 'message' => 'Pelajar sudah didaftarkan untuk sesi ini.']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pelajar berjaya didaftarkan untuk sesi ' . $sesiAktif->fld_krs_nama . '.',
            'data'    => [
                'matric_number' => $pelajar->fld_pel_nomat,
                'name'          => $pelajar->pengguna?->fld_user_nama ?? 'No Name',
                'program'       => $pelajar->fld_pel_jurusan,
                'status'        => 'Registered'
            ]
        ]);
    }

    /**
     * Bulk enroll students from a CSV file into the active session.
     */
    public function registerBulk(Request $request)
    {
        // Halaman ini menunggu JSON, jadi ralat dipulangkan sebagai JSON dan bukan redirect
        $semak = Validator::make($request->all(), ['csv_file' => 'required|file|mimes:csv,txt|max:1024']);
        if ($semak->fails()) {
            return response()->json(['success' => false, 'message' => 'Sila muat naik fail CSV yang tidak melebihi 1 MB.']);
        }

        $sesiAktif = $this->getActiveSesi();
        if (!$sesiAktif) {
            return response()->json(['success' => false, 'message' => 'Tiada sesi kursus aktif. Sila hubungi Penyelaras Kursus.']);
        }

        $penyelaras = penyelarassig::where('fld_user_id', Auth::id())->first();
        if (!$penyelaras || !$penyelaras->fld_sig_id) {
            return response()->json(['success' => false, 'message' => 'Akaun anda tidak dikaitkan dengan mana-mana SIG.']);
        }

        $file       = $request->file('csv_file');
        $fileHandle = fopen($file->getRealPath(), 'r');
        $registeredStudents = [];
        $errors             = [];
        $bilangan           = 0;
        while (($row = fgetcsv($fileHandle, 1000, ',')) !== false) {
            // Excel menambah BOM di permulaan fail CSV UTF-8
            $matric = trim(str_replace("\u{FEFF}", '', $row[0] ?? ''));
            if (empty($matric)) continue;

            if (++$bilangan > 500) {
                $errors[] = 'Hanya 500 baris pertama diproses bagi setiap fail';
                break;
            }
            if (!mb_check_encoding($matric, 'UTF-8') || strlen($matric) > 50) {
                $errors[] = "Baris $bilangan (Nombor matrik tidak sah)";
                continue;
            }

            $pelajar = pelajar::with('pengguna')->where('fld_pel_nomat', $matric)->first();

            if (!$pelajar) {
                $errors[] = $matric . ' (Tidak ditemui dalam sistem)';
                continue;
            }
            $matric = $pelajar->fld_pel_nomat;

            $alreadyEnrolled = PendaftaranPelajar::where('fld_pel_nomat', $matric)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->exists();

            if ($alreadyEnrolled) {
                $errors[] = $matric . ' (Sudah didaftarkan untuk sesi ini)';
                continue;
            }

            $daftar = PendaftaranPelajar::firstOrCreate(
                ['fld_pel_nomat' => $matric, 'fld_krs_id' => $sesiAktif->fld_krs_id],
                ['fld_sig_id' => $penyelaras->fld_sig_id]
            );
            if (!$daftar->wasRecentlyCreated) {
                $errors[] = $matric . ' (Sudah didaftarkan untuk sesi ini)';
                continue;
            }

            $registeredStudents[] = [
                'matric_number' => $pelajar->fld_pel_nomat,
                'name'          => $pelajar->pengguna?->fld_user_nama ?? 'No Name',
                'program'       => $pelajar->fld_pel_jurusan,
                'status'        => 'Registered'
            ];
        }

        fclose($fileHandle);

        return response()->json([
            'success'    => true,
            'registered' => $registeredStudents,
            'errors'     => $errors
        ]);
    }
}
