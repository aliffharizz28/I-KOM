<?php

namespace App\Http\Controllers;

use App\Models\kursus;
use App\Models\PendaftaranPelajar;
use App\Models\penghantaran;
use App\Models\tugasan;
use App\Support\FailLampiran;
use Illuminate\Support\Facades\Auth;

// Semua kegagalan memberi 404 (bukan 403) supaya kewujudan fail orang lain tidak didedahkan
class FailPenghantaranController extends Controller
{
    // Papar fail penghantaran kepada pelajar yang menghantarnya (termasuk ahli kumpulan)
    // atau penyelaras SIG bagi tugasan tersebut sahaja.
    public function show(string $filename)
    {
        $user  = Auth::user();
        $query = penghantaran::where('fld_pgh_fail', $filename);

        if ($user->fld_user_role == 3 && $user->pelajar) {
            $query->where('fld_pel_nomat', $user->pelajar->fld_pel_nomat);
        } elseif ($user->fld_user_role == 2 && $user->penyelarassig) {
            $sigId = $user->penyelarassig->fld_sig_id;
            $query->whereHas('tugasan', fn($q) => $q->where('fld_sig_id', $sigId));
        } else {
            abort(404);
        }

        $penghantaran = $query->first();
        abort_unless($penghantaran, 404);

        return FailLampiran::papar($penghantaran->fld_pgh_fail, 'lampiran_penghantaran');
    }

    // Lampiran tugasan: penyelaras SIG berkenaan, atau pelajar SIG itu bagi tugasan yang telah disiarkan.
    public function lampiran(string $filename)
    {
        $user  = Auth::user();
        $query = tugasan::where('fld_tgs_file', $filename);

        if ($user->fld_user_role == 3 && $user->pelajar && $sesiAktif = kursus::getActive()) {
            $sigId = PendaftaranPelajar::where('fld_pel_nomat', $user->pelajar->fld_pel_nomat)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->value('fld_sig_id');
            abort_unless($sigId, 404);
            $query->where('fld_sig_id', $sigId)
                ->where('fld_krs_id', $sesiAktif->fld_krs_id)
                ->where('is_published', 1);
        } elseif ($user->fld_user_role == 2 && $user->penyelarassig?->fld_sig_id) {
            $query->where('fld_sig_id', $user->penyelarassig->fld_sig_id);
        } else {
            abort(404);
        }

        $tugasan = $query->first();
        abort_unless($tugasan, 404);

        return FailLampiran::papar($tugasan->fld_tgs_file, 'lampiran_tugasan');
    }
}
