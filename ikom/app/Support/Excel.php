<?php

namespace App\Support;

// Bantuan untuk laporan .xls (jadual HTML yang dibuka dalam Excel)
class Excel
{
    // Teks yang bermula dengan = + - @ dijalankan sebagai formula oleh Excel; tanda ' menghalangnya
    public static function sel($nilai): string
    {
        $teks = (string) $nilai;
        if (strlen($teks) > 1 && preg_match('/^\s*[=+\-@]/u', $teks)) {
            $teks = "'" . $teks;
        }

        return htmlspecialchars($teks);
    }

    public static function pengepala(string $jenis, string $sigNama): array
    {
        $sig = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $sigNama), '_');

        return [
            'Content-Type'        => 'application/vnd.ms-excel',
            'Content-Disposition' => 'attachment; filename="' . $jenis . '_' . $sig . '_' . date('Ymd_His') . '.xls"',
        ];
    }
}
