<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class tugasan extends Model
{
    protected $table = 'tugasan';
    protected $primaryKey = 'fld_tgs_id';
    protected $fillable = [
        'fld_tgs_id',
        'fld_tgs_nama',
        'fld_tgs_desc',
        'fld_tgs_tarikh',
        'fld_tgs_jenis',
        'fld_tgs_status',
        'is_published',
        'fld_sig_id',
        'fld_tgs_file',
        'fld_krs_id',
    ];

    // Tarikh disemak sendiri kerana status hanya dikemas kini apabila penyelaras membuka halaman Tugasan
    public function masihDibuka(): bool
    {
        return $this->fld_tgs_status === 'Aktif'
            && Carbon::parse($this->fld_tgs_tarikh)->startOfDay()->gte(Carbon::today());
    }

    // Tugasan dan subkriteria dipadankan melalui nama; huruf besar/kecil diabaikan seperti dalam pangkalan data
    public static function kunciNama(?string $nama): string
    {
        return mb_strtolower(trim((string) $nama));
    }

    public static function untukSubkriteria($tugasans, $sub): ?self
    {
        return $tugasans->first(fn ($t) => self::kunciNama($t->fld_tgs_nama) === self::kunciNama($sub->fld_sub_nama));
    }

    // Hubungan dengan model SIG
    public function sig()
    {
        return $this->belongsTo(sig::class, 'fld_sig_id', 'fld_sig_id');
    }

    // Hubungan dengan model Penghantaran
    public function penghantaran()
    {
        return $this->hasMany(penghantaran::class, 'fld_tgs_id', 'fld_tgs_id');
    }
}
