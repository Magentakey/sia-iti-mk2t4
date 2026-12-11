<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LetterRequest extends Model
{
    use HasUlids;

    public const TYPES = [
        'aktif_kuliah' => 'Surat keterangan aktif kuliah',
        'kelakuan_baik' => 'Surat keterangan kelakuan baik',
        'pengantar_magang' => 'Surat pengantar magang atau KP',
        'keterangan_nilai' => 'Surat keterangan nilai',
        'lainnya' => 'Lainnya',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
