<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\kriteria;
use App\Models\subkriteria;
use App\Models\subkriteriaDesc;
use App\Models\SigSubkriteria;
use App\Models\penyelarassig;

class subkriteriaController extends Controller
{
    /**
     * Get the SIG ID of the cur4
     * recently logged-in penyelaras.
     */
    private function getCurrentSigId(): ?string
    {
        $penyelaras = penyelarassig::where('fld_user_id', Auth::id())->first();
        return $penyelaras?->fld_sig_id;
    }

    public function index()
    {
        $sigId = $this->getCurrentSigId();

        // Load all kriteria; for each kriteria also eager-load this SIG's allocations
        $kriterias = kriteria::with(['sigSubkriteria' => function ($q) use ($sigId) {
            $q->where('fld_sig_id', $sigId)->with('subkriteria.descriptions');
        }])->get();

        // All available subkriteria as the global pool for the dropdown
        $subkriterias = subkriteria::with('descriptions')->get();

        return view('subkriteria', compact('kriterias', 'subkriterias', 'sigId'));
    }

    public function store(Request $request)
    {
        $sigId = $this->getCurrentSigId();

        if (!$sigId) {
            return redirect()->back()->with('error', 'Akaun anda tidak dikaitkan dengan mana-mana SIG.');
        }

        $semak = Validator::make($request->all(), [
            'active_krit_ids'   => 'nullable|array',
            'active_krit_ids.*' => 'required|integer|exists:kriteria,fld_krit_id',
            'krit_id'           => 'nullable|array|max:500',
            'krit_id.*'         => 'required|integer|exists:kriteria,fld_krit_id',
            'sub_id'            => 'nullable|array|max:500',
            'sub_id.*'          => 'required|integer|exists:subkriteria,fld_sub_id',
            'markah'            => 'nullable|array|max:500',
            'markah.*'          => 'required|numeric|between:0,100',
        ]);
        if ($semak->fails()) {
            return redirect()->back()->with('error', 'Rubrik tidak disimpan. Sila pilih subkriteria dan masukkan markah antara 0 hingga 100 bagi setiap baris.');
        }

        // Build a map: krit_id => [sub_ids still in the form]
        $submittedSubsByKrit = [];

        // Seed from active_krit_ids so kriteria with ZERO rows is still processed
        foreach ($request->input('active_krit_ids') ?? [] as $krit_id) {
            if (!isset($submittedSubsByKrit[$krit_id])) {
                $submittedSubsByKrit[$krit_id] = [];
            }
        }

        // Populate with actually submitted sub_ids & markah
        $submittedRows = []; // [ "krit_id-sub_id" => [krit_id, sub_id, markah], ... ]
        if ($request->filled('krit_id')) {
            foreach ($request->krit_id as $index => $krit_id) {
                $sub_id = $request->sub_id[$index] ?? null;
                $markah = $request->markah[$index] ?? 0;
                if (!empty($krit_id) && !empty($sub_id)) {
                    $submittedSubsByKrit[$krit_id][] = $sub_id;
                    $submittedRows["$krit_id-$sub_id"] = compact('krit_id', 'sub_id', 'markah');
                }
            }
        }

        // Jumlah subkriteria tidak boleh melebihi markah penuh kriteria; jika tidak, markah akhir melebihi 100%
        $jumlah = collect($submittedRows)->groupBy('krit_id')->map(fn ($baris) => round($baris->sum('markah'), 2));
        foreach (kriteria::whereIn('fld_krit_id', $jumlah->keys())->get() as $kriteria) {
            if ($jumlah[$kriteria->fld_krit_id] > (float) $kriteria->fld_krit_markah) {
                return redirect()->back()->with('error', "Rubrik tidak disimpan. Jumlah markah bagi \"{$kriteria->fld_krit_nama}\" melebihi {$kriteria->fld_krit_markah}%.");
            }
        }

        DB::transaction(function () use ($submittedSubsByKrit, $submittedRows, $sigId) {
        // Step 1: For each kriteria visible in the form, delete the SIG's old allocations
        // that are no longer submitted (handles deleted rows AND fully-cleared kriteria).
        foreach ($submittedSubsByKrit as $krit_id => $submittedSubIds) {
            $submittedSubIds = array_values(array_filter($submittedSubIds));

            $toDelete = SigSubkriteria::where('fld_sig_id', $sigId)
                ->where('fld_krit_id', $krit_id)
                ->whereNotIn('fld_sub_id', $submittedSubIds)
                ->pluck('fld_sub_id')
                ->toArray();

            if (!empty($toDelete)) {
                SigSubkriteria::where('fld_sig_id', $sigId)
                    ->where('fld_krit_id', $krit_id)
                    ->whereIn('fld_sub_id', $toDelete)
                    ->delete();
            }
        }

        // Step 2: Upsert the remaining submitted rows (insert new, update existing markah)
        foreach ($submittedRows as $row) {
            SigSubkriteria::updateOrCreate(
                [
                    'fld_sig_id'  => $sigId,
                    'fld_krit_id' => $row['krit_id'],
                    'fld_sub_id'  => $row['sub_id'],
                ],
                [
                    'fld_sub_markah' => $row['markah'],
                ]
            );
        }

        });

        return redirect()->back()->with('success', 'Perubahan subkriteria berjaya disimpan.');
    }

    public function createSubkriteria(Request $request)
    {
        $request->validate([
            'fld_sub_nama' => 'required|string|max:255|unique:subkriteria,fld_sub_nama',
            'descriptions' => 'required|array|min:1|max:50',
            'descriptions.*.text' => 'required|string|max:500',
            'descriptions.*.markah' => 'required|integer|min:1|max:100',
        ], [
            'fld_sub_nama.required' => 'Nama subkriteria diperlukan.',
            'fld_sub_nama.unique' => 'Subkriteria ini sudah wujud.',
            'fld_sub_nama.max' => 'Nama subkriteria tidak boleh melebihi 255 aksara.',
            'descriptions.required' => 'Sila tambah sekurang-kurangnya satu penerangan.',
            'descriptions.min' => 'Sila tambah sekurang-kurangnya satu penerangan.',
            'descriptions.max' => 'Penerangan tidak boleh melebihi 50.',
            'descriptions.*.text.required' => 'Penerangan tidak boleh kosong.',
            'descriptions.*.markah.required' => 'Markah penerangan diperlukan.',
            'descriptions.*.markah.min' => 'Markah mestilah sekurang-kurangnya 1.',
        ]);

        $sub = DB::transaction(function () use ($request) {
            $sub = subkriteria::create([
                'fld_sub_nama' => $request->fld_sub_nama,
            ]);

            // Create description items
            foreach ($request->descriptions as $desc) {
                subkriteriaDesc::create([
                    'fld_sub_id'      => $sub->fld_sub_id,
                    'fld_desc_text'   => $desc['text'],
                    'fld_desc_markah' => $desc['markah'],
                ]);
            }

            return $sub;
        });

        // Reload with descriptions
        $sub->load('descriptions');

        return response()->json([
            'success'     => true,
            'message'     => 'Subkriteria berjaya dicipta!',
            'subkriteria' => $sub,
        ]);
    }
}
