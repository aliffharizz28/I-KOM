<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\pelajar;
use App\Models\penilaian;
use App\Models\keputusan;
use App\Models\penyelarassig;
use App\Models\kriteria;
use App\Models\SigSubkriteria;
use App\Models\kursus;
use App\Models\PendaftaranPelajar;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Support\Excel;

class penilaianController extends Controller
{
    public function index()
    {
        $user       = Auth::user();
        $penyelaras = penyelarassig::where('fld_user_id', $user->fld_user_id)->first();
        $sesiAktif  = kursus::getActive();

        if (!$penyelaras) {
            return view('penilaian', [
                'pelajars'     => collect(),
                'sigNama'      => 'Tiada SIG',
                'sigLogo'      => null,
                'sigId'        => null,
                'sesiAktif'    => $sesiAktif,
                'publishStatus' => 0,
            ]);
        }

        $sigId = $penyelaras->fld_sig_id;

        // Fetch students enrolled in the ACTIVE session for this SIG
        $pelajarIds = $sesiAktif
            ? PendaftaranPelajar::where('fld_sig_id', $sigId)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->pluck('fld_pel_nomat')
            : collect();

        $pelajars = pelajar::with('pengguna')
            ->whereIn('fld_pel_nomat', $pelajarIds)
            ->get();

        foreach ($pelajars as $pelajar) {
            $nomat = strtolower($pelajar->fld_pel_nomat);
            $pelajar->has_pic = true;
            if ($pelajar->fld_pel_pic && file_exists(public_path('storage/' . $pelajar->fld_pel_pic))) {
                $pelajar->final_pic_url = asset('storage/' . $pelajar->fld_pel_pic);
            } else {
                $pelajar->final_pic_url = asset('pic/' . $nomat . '.jpg');
            }
        }

        $sig          = $penyelaras->sig;
        $sigNama      = $sig ? $sig->fld_sig_nama : 'SIG';
        $logoMaps = [
            'Intelligence Machines Club' => 'imachine.png',
            'CyberHack & Ethic' => 'cyber.png',
            'Inovasi Bisnes' => 'ibisnes.png',
            'Interactive Multimedia Club' => 'imec.png',
            'Mobile Application Development Club' => 'mad.png',
            'Autonomous Robot and Vision Systems' => 'arvis.png',
            'Programming Club' => 'pc.png',
            'Video Innovation Club' => 'vic.png',
        ];
        
        $logoFile = $sig ? ($logoMaps[$sig->fld_sig_nama] ?? null) : null;
        $sigLogo = $logoFile ? 'pic/logoSIG/' . $logoFile : null;
        
        $publishStatus = $sig ? $sig->fld_publish_status : 0;

        return view('penilaian', compact('pelajars', 'sigNama', 'sigLogo', 'sigId', 'publishStatus', 'sesiAktif'));
    }

    public function markah($nomat)
    {
        $user       = Auth::user();
        $penyelaras = penyelarassig::where('fld_user_id', $user->fld_user_id)->first();
        $sesiAktif  = kursus::getActive();

        if (!$penyelaras) {
            return redirect()->route('penilaian')->with('error', 'Anda tidak mempunyai SIG.');
        }

        $sigId = $penyelaras->fld_sig_id;

        // Ensure student is enrolled in this SIG for the active session
        $enrolled = $sesiAktif
            ? PendaftaranPelajar::where('fld_pel_nomat', $nomat)
                ->where('fld_sig_id', $sigId)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->exists()
            : false;

        if (!$enrolled) {
            return redirect()->route('penilaian')->with('error', 'Pelajar tidak didaftarkan dalam sesi aktif SIG ini.');
        }

        $pelajar = pelajar::with('pengguna')->where('fld_pel_nomat', $nomat)->firstOrFail();
        $nomatLower = strtolower($pelajar->fld_pel_nomat);
        if ($pelajar->fld_pel_pic && file_exists(public_path('storage/' . $pelajar->fld_pel_pic))) {
            $pelajar->final_pic_url = asset('storage/' . $pelajar->fld_pel_pic);
        } else {
            $pelajar->final_pic_url = asset('pic/' . $nomatLower . '.jpg');
        }
        $sig     = $penyelaras->sig;
        $sigNama = $sig ? $sig->fld_sig_nama : 'SIG';

        // Get all criteria with their SIG-specific subkriteria + descriptions
        $kriterias = kriteria::with(['sigSubkriteria' => function($q) use ($sigId) {
            $q->where('fld_sig_id', $sigId)->with('subkriteria.descriptions');
        }])->get();

        // Map sigSubkriteria to subkriteria for view compatibility
        foreach ($kriterias as $k) {
            $k->subkriteria = $k->sigSubkriteria->map(function($sigSub) {
                $sub = $sigSub->subkriteria;
                if ($sub) {
                    $sub->fld_sub_markah = $sigSub->fld_sub_markah;
                }
                return $sub;
            })->filter();
        }

        // Load existing marks for this student from the JSON detail fields
        $penilaianRows = penilaian::where('fld_pel_nomat', $nomat)
            ->whereNotNull('fld_krit_id')
            ->where('fld_krs_id', $sesiAktif ? $sesiAktif->fld_krs_id : null)
            ->get();
            
        $existingMarks = [];
        foreach ($penilaianRows as $row) {
            $details = $row->fld_markah_detail; // Casted as array in model
            if (is_array($details)) {
                foreach ($details as $descId => $mark) {
                    $existingMarks[$descId] = $mark;
                }
            }
        }

        $keputusan = keputusan::where('fld_pel_nomat', $nomat)
            ->where('fld_krs_id', $sesiAktif ? $sesiAktif->fld_krs_id : null)
            ->first();
        $existingKomen = $keputusan ? $keputusan->fld_nilai_komen : '';

        // Fetch assignment marks (penghantaran) mapped to subkriteria
        $tugasans = \App\Models\tugasan::where('fld_sig_id', $sigId)
            ->where('fld_krs_id', $sesiAktif ? $sesiAktif->fld_krs_id : null)
            ->get();
        $penghantarans = \App\Models\penghantaran::where('fld_pel_nomat', $nomat)->get()->keyBy('fld_tgs_id');
        $assignmentScores = [];
        
        // Fetch attendance score
        $attendancePercentage = $pelajar->peratusan_kehadiran;
        
        foreach ($kriterias as $k) {
            foreach ($k->subkriteria as $sub) {
                if (strtolower(trim($sub->fld_sub_nama)) === 'kehadiran') {
                    $assignmentScores[$sub->fld_sub_id] = [
                        'score' => $attendancePercentage,
                        'max' => 100,
                        'is_attendance' => true
                    ];
                    continue;
                }

                $matchedTgs = \App\Models\tugasan::untukSubkriteria($tugasans, $sub);
                if ($matchedTgs) {
                    $pgh = $penghantarans->get($matchedTgs->fld_tgs_id);
                    $score = $pgh ? floatval($pgh->fld_pgh_markah) : 0;
                    $assignmentScores[$sub->fld_sub_id] = [
                        'score' => $score,
                        'max' => 10,
                        'is_attendance' => false
                    ];
                }
            }
        }

        return view('penilaianMarkah', compact('pelajar', 'kriterias', 'sigNama', 'sigId', 'existingMarks', 'existingKomen', 'assignmentScores'));
    }

    /**
     * Save marks for a student.
     * Each description input is saved as a row in the penilaian table.
     * The kriteria-level percentage is calculated server-side.
     */
    public function simpan(Request $request, $nomat)
    {
        $user = Auth::user();
        $penyelaras = penyelarassig::where('fld_user_id', $user->fld_user_id)->first();

        if (!$penyelaras) {
            return response()->json(['success' => false, 'message' => 'Anda tidak mempunyai SIG.'], 403);
        }

        $sigId     = $penyelaras->fld_sig_id;
        $sesiAktif = kursus::getActive();

        // Ensure the student is enrolled in the active session for this SIG
        $enrolled = $sesiAktif
            ? PendaftaranPelajar::where('fld_pel_nomat', $nomat)
                ->where('fld_sig_id', $sigId)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->exists()
            : false;

        if (!$enrolled) {
            return response()->json(['success' => false, 'message' => 'Pelajar tidak didaftarkan dalam sesi aktif SIG ini.'], 404);
        }

        $semak = Validator::make($request->all(), [
            'marks'           => 'nullable|array|max:1000',
            'marks.*'         => 'array',
            'marks.*.krit_id' => 'required|integer',
            'marks.*.desc_id' => 'required|integer',
            'marks.*.markah'  => 'required|numeric|min:0',
            'komen'           => 'nullable|string|max:5000',
        ], [
            'komen.max' => 'Komen tidak boleh melebihi 5000 aksara.',
            'marks*'    => 'Markah yang dihantar tidak sah.',
        ]);
        if ($semak->fails()) {
            return response()->json(['success' => false, 'message' => $semak->errors()->first()], 422);
        }

        $pelajar = pelajar::where('fld_pel_nomat', $nomat)->first();
        $nomat   = $pelajar->fld_pel_nomat;

        $marks = $request->input('marks') ?? [];
        $komen = $request->input('komen') ?? '';

        // Load all kriterias with SIG-specific subkriteria and descriptions for percentage calculation
        $kriterias = kriteria::with(['sigSubkriteria' => function($q) use ($sigId) {
            $q->where('fld_sig_id', $sigId)->with('subkriteria.descriptions');
        }])->get();

        // Map and key by kriteria ID
        foreach ($kriterias as $k) {
            $k->subkriteria = $k->sigSubkriteria->map(function($sigSub) {
                $sub = $sigSub->subkriteria;
                if ($sub) {
                    $sub->fld_sub_markah = $sigSub->fld_sub_markah;
                }
                return $sub;
            })->filter();
        }
        $kriterias = $kriterias->keyBy('fld_krit_id');

        // Fetch assignment marks (penghantaran) mapped to subkriteria
        $tugasans = \App\Models\tugasan::where('fld_sig_id', $sigId)
            ->where('fld_krs_id', $sesiAktif ? $sesiAktif->fld_krs_id : null)
            ->get();
        $penghantarans = \App\Models\penghantaran::where('fld_pel_nomat', $nomat)->get()->keyBy('fld_tgs_id');

        // Markah penuh bagi setiap penerangan dalam rubrik SIG ini
        $markahPenuh = [];
        foreach ($kriterias as $k) {
            foreach ($k->subkriteria as $sub) {
                foreach ($sub->descriptions as $desc) {
                    $markahPenuh[$k->fld_krit_id][$desc->fld_desc_id] = (float) $desc->fld_desc_markah;
                }
            }
        }

        DB::beginTransaction();
        try {
            // Kunci pendaftaran pelajar supaya dua simpanan serentak tidak menghasilkan rekod berganda
            PendaftaranPelajar::where('fld_pel_nomat', $nomat)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->lockForUpdate()
                ->first();

            // Group marks by krit_id; hanya penerangan dalam rubrik SIG ini, dan tidak melebihi markah penuh
            $marksByKriteria = [];
            foreach ($marks as $mark) {
                $penuh = $markahPenuh[$mark['krit_id']][$mark['desc_id']] ?? null;
                if ($penuh === null) continue;
                $marksByKriteria[$mark['krit_id']][$mark['desc_id']] = min((float) $mark['markah'], $penuh);
            }

            // Remove old marks for this student to maintain the 7-row flat structure
            // Remove old marks for this student scoped to the ACTIVE session only
            penilaian::where('fld_pel_nomat', $nomat)
                ->where('fld_krs_id', $sesiAktif ? $sesiAktif->fld_krs_id : null)
                ->delete();

            $overallScore = 0;

            foreach ($kriterias as $kriteria) {
                $kritId = $kriteria->fld_krit_id;
                $kriteriaEarned = 0;
                $descMarksForKriteria = $marksByKriteria[$kritId] ?? [];

                foreach ($kriteria->subkriteria as $sub) {
                    $subWeight = $sub->fld_sub_markah; 
                    
                    $attendancePercentage = $pelajar->peratusan_kehadiran;
                    $matchedTgs = \App\Models\tugasan::untukSubkriteria($tugasans, $sub);

                    if (strtolower(trim($sub->fld_sub_nama)) === 'kehadiran') {
                        // Attendance is out of 100%
                        $subPercentage = ($attendancePercentage / 100) * $subWeight;
                    } else if ($matchedTgs) {
                        // It is an assignment. Pull mark from penghantaran.
                        $pgh = $penghantarans->get($matchedTgs->fld_tgs_id);
                        $tgsScore = $pgh ? floatval($pgh->fld_pgh_markah) : 0;
                        
                        // Assignment is out of 10
                        $subPercentage = ($tgsScore / 10) * $subWeight;
                    } else {
                        // It is a standard subkriteria with descriptions
                        $descTotalMax = 0;
                        $descTotalEarned = 0;

                        foreach ($sub->descriptions as $desc) {
                            $descTotalMax += $desc->fld_desc_markah;
                            $descId = $desc->fld_desc_id;
                            
                            if (isset($descMarksForKriteria[$descId])) {
                                $descTotalEarned += $descMarksForKriteria[$descId];
                            }
                        }

                        if ($descTotalMax > 0) {
                            $subPercentage = ($descTotalEarned / $descTotalMax) * $subWeight;
                        } else {
                            $subPercentage = 0;
                        }
                    }

                    $kriteriaEarned += $subPercentage;
                }

                $overallScore += $kriteriaEarned;

                // Save ONE row per kriteria, injecting the raw marks into fld_markah_detail
                penilaian::create([
                    'fld_pel_nomat'    => $nomat,
                    'fld_krit_id'      => $kritId,
                    'fld_nilai_markah' => round($kriteriaEarned, 2),
                    'fld_sig_id'       => $sigId,
                    'fld_krs_id'       => $sesiAktif ? $sesiAktif->fld_krs_id : null,
                    'fld_markah_detail' => empty($descMarksForKriteria) ? null : $descMarksForKriteria,
                ]);
            }

            // Bundarkan dahulu supaya gred sentiasa sepadan dengan markah yang dipaparkan
            $overallScore = round($overallScore, 2);
            $grade = $this->calculateGrade($overallScore);

            keputusan::updateOrCreate(
                [
                    'fld_pel_nomat' => $nomat,
                    'fld_sig_id'    => $sigId,
                    'fld_krs_id'    => $sesiAktif ? $sesiAktif->fld_krs_id : null,
                ],
                [
                    'fld_total_markah' => round($overallScore, 2),
                    'fld_nilai_gred'   => $grade,
                    'fld_nilai_komen'  => $komen,
                    'fld_sig_id'       => $sigId,
                    'fld_krs_id'       => $sesiAktif ? $sesiAktif->fld_krs_id : null,
                ]
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Markah berjaya disimpan!',
                'overallScore' => round($overallScore, 2),
                'grade' => $grade,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Ralat simpan penilaian: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Markah gagal disimpan. Sila cuba lagi.',
            ], 500);
        }
    }

    /**
     * Calculate grade based on overall score
     */
    private function calculateGrade($score)
    {
        if ($score >= 80) return 'A';
        if ($score >= 75) return 'A-';
        if ($score >= 70) return 'B+';
        if ($score >= 65) return 'B';
        if ($score >= 60) return 'B-';
        if ($score >= 55) return 'C+';
        if ($score >= 50) return 'C';
        if ($score >= 45) return 'C-';
        if ($score >= 40) return 'D';
        return 'F';
    }

    public function updatePublishStatus(Request $request)
    {
        $request->validate(['status' => 'required|in:0,1,2']);

        $user = Auth::user();
        $penyelaras = penyelarassig::where('fld_user_id', $user->fld_user_id)->first();
        if (!$penyelaras || !$penyelaras->sig) {
            return response()->json(['success' => false, 'message' => 'Anda tidak mempunyai SIG.']);
        }

        $sig = $penyelaras->sig;
        $sig->fld_publish_status = $request->status;
        $sig->save();

        return response()->json(['success' => true]);
    }

    public function exportCSV()
    {
        $user = Auth::user();
        if ($user->fld_user_role != 2) {
            return redirect()->route('penilaian')->with('error', 'Akses ditolak.');
        }

        $penyelaras = penyelarassig::where('fld_user_id', $user->fld_user_id)->first();
        if (!$penyelaras || !$penyelaras->sig) {
            return redirect()->route('penilaian')->with('error', 'Kumpulan SIG tidak ditemui.');
        }

        $sigId    = $penyelaras->fld_sig_id;
        $sigNama  = $penyelaras->sig->fld_sig_nama;

        $sesiAktif = kursus::getActive();

        // Only export students enrolled in the active session
        $pelajarIds = $sesiAktif
            ? PendaftaranPelajar::where('fld_sig_id', $sigId)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->pluck('fld_pel_nomat')
            : collect();

        $pelajars = pelajar::with(['pengguna', 'penilaian' => fn($q) => $q->where('fld_krs_id', $sesiAktif?->fld_krs_id)])
                           ->whereIn('fld_pel_nomat', $pelajarIds)
                           ->orderBy('fld_pel_nomat', 'asc')
                           ->get();

        $keputusans = \App\Models\keputusan::whereIn('fld_pel_nomat', $pelajarIds)
                           ->where('fld_krs_id', $sesiAktif ? $sesiAktif->fld_krs_id : null)
                           ->get()
                           ->keyBy('fld_pel_nomat');

        $kriterias = kriteria::orderBy('fld_krit_id', 'asc')->get();


        $callback = function() use($pelajars, $kriterias, $keputusans, $sigNama, $sesiAktif) {
            $totalCols = 6 + count($kriterias);
            
            // Output standard Excel HTML header with UTF-8 BOM
            echo "\xEF\xBB\xBF";
            echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
            echo '<head>';
            echo '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />';
            echo '<style>';
            echo '
                table {
                    border-collapse: collapse;
                    font-family: \'Segoe UI\', Arial, sans-serif;
                }
                th {
                    background-color: #1e3a8a;
                    color: #ffffff;
                    border: 1px solid #cbd5e1;
                    padding: 10px;
                    font-weight: bold;
                    text-align: center;
                    font-size: 11pt;
                }
                td {
                    border: 1px solid #e2e8f0;
                    padding: 8px;
                    font-size: 10pt;
                    vertical-align: middle;
                }
                .text-center {
                    text-align: center;
                }
                .text-left {
                    text-align: left;
                }
                .zebra {
                    background-color: #f8fafc;
                }
                .total-row {
                    font-weight: bold;
                    background-color: #f1f5f9;
                }
                .title-header {
                    font-size: 16pt;
                    font-weight: bold;
                    color: #1e3a8a;
                    text-align: center;
                }
                .subtitle-header {
                    font-size: 11pt;
                    color: #64748b;
                    text-align: center;
                }
            ';
            echo '</style>';
            echo '</head>';
            echo '<body>';
            
            echo '<table>';
            
            // Title Rows
            echo '<tr><td colspan="' . $totalCols . '" class="title-header" style="border:none;">LAPORAN PENILAIAN MARKAH</td></tr>';
            echo '<tr><td colspan="' . $totalCols . '" class="subtitle-header" style="border:none;">KUMPULAN SIG: ' . htmlspecialchars(strtoupper($sigNama)) . '</td></tr>';
            if ($sesiAktif) {
                echo '<tr><td colspan="' . $totalCols . '" class="subtitle-header" style="border:none;">SESI: ' . htmlspecialchars($sesiAktif->fld_krs_nama . ' ' . $sesiAktif->fld_krs_tahun) . ' (' . htmlspecialchars($sesiAktif->fld_krs_semester) . ')</td></tr>';
            }
            echo '<tr><td colspan="' . $totalCols . '" class="subtitle-header" style="border:none; font-style:italic;">Tarikh Dijana: ' . date('d/m/Y H:i:s') . '</td></tr>';
            echo '<tr><td colspan="' . $totalCols . '" style="border:none; height:15px;"></td></tr>';
            
            // Header
            echo '<thead>';
            echo '<tr>';
            echo '<th style="background-color: #1e3a8a; color: #ffffff;">No. Matrik</th>';
            echo '<th style="background-color: #1e3a8a; color: #ffffff;">Nama Pelajar</th>';
            echo '<th style="background-color: #1e3a8a; color: #ffffff;">Tahun</th>';
            echo '<th style="background-color: #1e3a8a; color: #ffffff;">Jurusan</th>';
            foreach ($kriterias as $k) {
                echo '<th style="background-color: #1e3a8a; color: #ffffff;">' . htmlspecialchars($k->fld_krit_nama) . ' (' . $k->fld_krit_markah . '%)</th>';
            }
            echo '<th style="background-color: #0f766e; color: #ffffff;">Markah Keseluruhan (%)</th>';
            echo '<th style="background-color: #0f766e; color: #ffffff;">Gred</th>';
            echo '</tr>';
            echo '</thead>';
            
            // Body
            echo '<tbody>';
            $isZebra = false;
            foreach ($pelajars as $pelajar) {
                $zebraStyle = $isZebra ? ' class="zebra"' : '';
                $isZebra = !$isZebra;
                
                echo '<tr' . $zebraStyle . '>';
                echo '<td class="text-center" style="vnd.ms-excel.numberformat:@">' . Excel::sel($pelajar->fld_pel_nomat) . '</td>';
                echo '<td class="text-left">' . Excel::sel($pelajar->pengguna->fld_user_nama ?? '-') . '</td>';
                echo '<td class="text-center">' . Excel::sel($pelajar->fld_pel_tahun) . '</td>';
                echo '<td class="text-left">' . Excel::sel($pelajar->fld_pel_jurusan) . '</td>';
                
                $studentMarks = $pelajar->penilaian->keyBy('fld_krit_id');
                foreach ($kriterias as $k) {
                    $mark = $studentMarks->get($k->fld_krit_id);
                    $val = $mark ? number_format($mark->fld_nilai_markah, 2) : '0.00';
                    echo '<td class="text-center">' . $val . '</td>';
                }
                
                $keputusan = $keputusans->get($pelajar->fld_pel_nomat);
                $totalMark = $keputusan ? number_format($keputusan->fld_total_markah, 2) : '0.00';
                $gred = $keputusan ? htmlspecialchars($keputusan->fld_nilai_gred) : '-';
                
                echo '<td class="text-center" style="font-weight:bold; background-color:#f0fdf4;">' . $totalMark . '</td>';
                echo '<td class="text-center" style="font-weight:bold; background-color:#f0fdf4;">' . $gred . '</td>';
                echo '</tr>';
            }
            echo '</tbody>';
            echo '</table>';
            echo '</body>';
            echo '</html>';
        };

        return response()->stream($callback, 200, Excel::pengepala('Laporan_Penilaian', $sigNama));
    }
}

