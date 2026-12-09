<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class AcademicPeriod extends Model
{
    use HasUlids;

    /** Pasangan kolom jendela waktu: [buka, tutup]. */
    public const WINDOWS = [
        ['krs_open_at', 'krs_close_at'],
        ['krs_change_open_at', 'krs_change_close_at'],
        ['class_start_at', 'class_end_at'],
        ['grade_open_at', 'grade_close_at'],
    ];

    protected $fillable = [
        'academic_year', 'semester', 'status',
        'krs_open_at', 'krs_close_at', 'krs_change_open_at', 'krs_change_close_at',
        'class_start_at', 'class_end_at', 'grade_open_at', 'grade_close_at',
    ];

    protected function casts(): array
    {
        return array_fill_keys(array_merge(...self::WINDOWS), 'datetime');
    }
}
