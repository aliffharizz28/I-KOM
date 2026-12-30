<?php

namespace App\Http\Controllers;

use App\Models\pengguna;
use App\Models\penyelarassig;
use App\Models\sig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SigCoordinatorController extends Controller
{
    public function index()
    {
        // Fetch all SIGs with their current Penyelaras and the Penyelaras' Pengguna details
        $dbSigs = sig::with('penyelarassig.pengguna')->get();

        // Fetch users with role 2 who are not assigned to any SIG yet
        $assignedIds = penyelarassig::pluck('fld_user_id')->toArray();
        $availablePenyelaras = pengguna::where('fld_user_role', 2)
                                       ->whereNotIn('fld_user_id', $assignedIds)
                                       ->get();

        return view('penyelarasSigRegistration', compact('dbSigs', 'availablePenyelaras'));
    }

    public function store(Request $request)
    {
        if ($ralat = $this->ralatLantikan($request)) {
            return $this->gagal($ralat);
        }

        // Halaman hanya memaparkan seorang penyelaras bagi setiap SIG; yang kedua akan mendapat akses tanpa kelihatan
        if (penyelarassig::where('fld_sig_id', $request->sig_id)->exists()) {
            return $this->gagal('SIG ini sudah ada penyelaras. Sila gunakan butang Kemaskini.');
        }

        // Link into penyelarassig table
        $ps = new penyelarassig();
        $ps->fld_user_id = $request->id;
        $ps->fld_sig_id = $request->sig_id;
        $ps->save();

        session()->flash('success', 'Penyelaras SIG berjaya ditambah!');
        return response()->json(['success' => true]);
    }

    public function update(Request $request)
    {
        // Find existing record in penyelarassig for this SIG, and update it
        $sigId = $request->input('sig_id');
        $ps = is_scalar($sigId) ? penyelarassig::where('fld_sig_id', (string) $sigId)->first() : null;
        if (!$ps) {
            return $this->gagal('Rekod Penyelaras SIG tidak dijumpai.', 404);
        }

        if ($ralat = $this->ralatLantikan($request, $ps)) {
            return $this->gagal($ralat);
        }

        $ps->fld_user_id = $request->id;
        $ps->save();

        session()->flash('success', 'Maklumat berjaya dikemaskini.');
        return response()->json(['success' => true]);
    }

    public function destroy(Request $request)
    {
        $user_id = $request->input('id');
        if (!is_scalar($user_id) || $user_id === '') {
            return $this->gagal('Penyelaras tidak dijumpai.');
        }

        // Remove relationship in penyelarassig only (unassign them)
        penyelarassig::where('fld_user_id', (string) $user_id)->delete();

        session()->flash('success', 'Penyelaras SIG berjaya dipadam.');
        return response()->json(['success' => true]);
    }

    // Hanya pengguna dengan peranan penyelaras (2) yang belum memegang SIG lain boleh dilantik
    private function ralatLantikan(Request $request, ?penyelarassig $sedia = null): ?string
    {
        $semak = Validator::make($request->all(), [
            'id' => [
                'bail', 'required', 'integer',
                Rule::exists('pengguna', 'fld_user_id')->where('fld_user_role', 2),
                Rule::unique('penyelarassig', 'fld_user_id')->ignore($sedia?->getKey(), 'fld_penyelaras_id'),
            ],
            'sig_id' => ['bail', 'required', 'string', Rule::exists('sig', 'fld_sig_id')],
        ], [
            'id.unique' => 'Penyelaras ini sudah dilantik untuk SIG lain.',
            'id.*'      => 'Pengguna yang dipilih bukan penyelaras yang sah.',
            'sig_id.*'  => 'Kumpulan SIG tidak ditemui.',
        ]);

        return $semak->fails() ? $semak->errors()->first() : null;
    }

    // Skrip halaman memuat semula halaman dan memaparkan mesej daripada sesi
    private function gagal(string $mesej, int $status = 422)
    {
        session()->flash('error', $mesej);
        return response()->json(['success' => false, 'message' => $mesej], $status);
    }
}
