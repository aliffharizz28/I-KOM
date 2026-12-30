<?php

namespace App\Http\Controllers;

use App\Models\penghantaran;
use Illuminate\Support\Facades\Auth;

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

        // 404 (bukan 403) supaya kewujudan fail orang lain tidak didedahkan
        $penghantaran = $query->first();
        abort_unless($penghantaran, 404);

        $path = storage_path('app/private/lampiran_penghantaran/' . $penghantaran->fld_pgh_fail);
        abort_unless(is_file($path), 404);

        return response()->file($path);
    }
}
