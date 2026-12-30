<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Fail yang dimuat naik (lampiran tugasan dan penghantaran pelajar), disimpan di luar folder awam
class FailLampiran
{
    // Nama rawak di hadapan: tidak boleh diteka dan dua fail dengan nama sama tidak bertindih
    public static function simpan(UploadedFile $fail, string $folder): string
    {
        $ext  = strtolower($fail->getClientOriginalExtension());
        $nama = pathinfo($fail->getClientOriginalName(), PATHINFO_FILENAME);
        $nama = trim(preg_replace('/[^\pL\pN ._()-]+/u', '_', $nama) ?? '', ' .');
        $nama = Str::random(20) . '_' . (Str::substr($nama, 0, 100) ?: 'fail') . '.' . $ext;

        if (!Storage::disk('local')->putFileAs($folder, $fail, $nama)) {
            throw new \RuntimeException("Fail tidak dapat disimpan dalam $folder");
        }

        return $nama;
    }

    public static function padam(?string $nama, string $folder): void
    {
        if ($nama) {
            Storage::disk('local')->delete("$folder/$nama");
        }
    }

    // $nama mesti datang daripada pangkalan data, bukan terus daripada URL
    public static function papar(string $nama, string $folder)
    {
        $laluan = storage_path("app/private/$folder/$nama");
        abort_unless(is_file($laluan), 404);

        // Hanya PDF dan gambar dibuka dalam pelayar; jenis lain dimuat turun
        $selamat = in_array(mime_content_type($laluan), ['application/pdf', 'image/jpeg', 'image/png'], true);

        return $selamat ? response()->file($laluan) : response()->download($laluan);
    }
}
