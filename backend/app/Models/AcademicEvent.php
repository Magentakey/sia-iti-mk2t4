<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class AcademicEvent extends Model
{
    use HasUlids;

    public const KINDS = ['kegiatan', 'seminar', 'libur', 'cuti_bersama', 'cuti_akademik', 'ujian', 'lainnya'];

    /** Jenis yang meniadakan perkuliahan pada tanggalnya. cuti_akademik sengaja tidak termasuk: staf atau dosen menyesuaikan jadwal pembelajaran sendiri. */
    public const NO_CLASS = ['libur', 'cuti_bersama'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }
}
