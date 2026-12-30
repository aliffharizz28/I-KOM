<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\pengguna;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    /** Show the email request form */
    public function showLinkRequestForm(): View
    {
        return view('forgotpassword');
    }

    /** Handle the email submission */
    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|string|email|max:255']);

        // Mailer "log" tidak menghantar e-mel sebenar, jadi jangan beritahu pengguna bahawa pautan telah dihantar
        if (config('mail.default') === 'log') {
            return back()->with('error', 'Penghantaran e-mel belum diaktifkan. Sila hubungi Penyelaras Kursus untuk menetapkan semula kata laluan.');
        }

        $emel = $request->email;

        // Dijalankan selepas respons dihantar supaya masa respons tidak mendedahkan sama ada e-mel wujud
        dispatch(fn () => self::hantarPautan($emel))->afterResponse();

        return back()->with('success', 'Jika e-mel ini berdaftar, pautan penetapan semula kata laluan akan dihantar. Sila semak e-mel anda.');
    }

    public static function hantarPautan(string $emel): void
    {
        $emel = pengguna::where('fld_user_email', $emel)->value('fld_user_email');
        if (!$emel) {
            return;
        }

        try {
            $token = Str::random(60);

            DB::table('password_resets')->updateOrInsert(
                ['email' => $emel],
                ['token' => Hash::make($token), 'created_at' => now()]
            );

            Mail::send('auth.verify', ['token' => $token, 'email' => $emel], function ($message) use ($emel) {
                $message->from(config('mail.from.address'), config('mail.from.name'));
                $message->to($emel)->subject('Pemberitahuan Penetapan Semula Kata Laluan');
            });
        } catch (\Exception $e) {
            Log::error('Gagal menghantar e-mel penetapan semula kata laluan: ' . $e->getMessage());
        }
    }
}
