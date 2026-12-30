<?php

namespace App\Http\Controllers;

use App\Models\pengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    // Hash bagi teks rawak yang tidak disimpan. Disemak apabila e-mel tidak wujud supaya masa respons
    // sama, jadi orang luar tidak boleh mengetahui e-mel mana yang berdaftar.
    private const HASH_KOSONG = '$2y$12$YFq8l5X.X5Oy6LTLq5XFo.3QR739EVd/hS0VqpiG7rwCTLiJg/I1S';

    public function authenticate(Request $request)
    {
        $request->validate([
            'email'    => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = pengguna::where('fld_user_email', $request->email)->first();
        $sah  = Hash::check($request->password, $user?->fld_user_pass ?: self::HASH_KOSONG);

        if (!$user || !$sah) {
            return back()->withErrors([
                'email' => 'E-mel atau kata laluan tidak sah.',
            ])->onlyInput('email');
        }

        // Log the user in through Laravel's authentication system
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('dashboard');
    }
}
