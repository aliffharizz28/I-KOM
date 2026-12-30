<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\pengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ResetPasswordController extends Controller
{
    /** Show the reset password form. */
    public function showResetForm(Request $request, string $token)
    {
        $emel = $request->query('email');

        return view('resetpassword', [
            'token' => $token,
            'email' => is_string($emel) ? $emel : null,
        ]);
    }

    /** Handle the password reset process. */
    public function updatePassword(Request $request)
    {
        $request->validate([
            'email'    => 'required|string|email|max:255',
            'token'    => 'required|string|max:255',
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'password.min'       => 'Kata laluan mestilah sekurang-kurangnya 8 aksara.',
            'password.max'       => 'Kata laluan tidak boleh melebihi 72 aksara.',
            'password.confirmed' => 'Pengesahan kata laluan tidak sepadan.',
            'password.letters'   => 'Kata laluan mesti mengandungi huruf.',
            'password.numbers'   => 'Kata laluan mesti mengandungi nombor.',
        ]);

        $reset = DB::table('password_resets')->where('email', $request->email)->first();

        // Satu mesej sahaja, supaya tidak mendedahkan e-mel mana yang ada permintaan
        $sah = $reset
            && Carbon::parse($reset->created_at)->addMinutes(60)->isFuture()
            && Hash::check($request->token, $reset->token);

        if (!$sah) {
            return back()->with('error', 'Pautan tidak sah atau telah tamat tempoh. Sila mohon semula.');
        }

        DB::transaction(function () use ($request) {
            pengguna::where('fld_user_email', $request->email)
                ->update(['fld_user_pass' => Hash::make($request->password)]);
            DB::table('password_resets')->where('email', $request->email)->delete();
        });

        return redirect('/login')->with('success', 'Kata laluan berjaya dikemaskini. Sila log masuk.');
    }
}
