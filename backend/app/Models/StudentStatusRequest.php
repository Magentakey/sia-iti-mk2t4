<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentStatusRequest extends Model
{
    use HasUlids;

    public const TYPES = ['cuti' => 'Cuti akademik', 'berhenti_studi' => 'Berhenti studi'];

    public const OPEN = ['diajukan', 'disetujui_dosen'];

    /** Batas total semester cuti yang disetujui selama studi. */
    public const MAX_LEAVE = 2;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['pa_decided_at' => 'datetime', 'dean_decided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'period_id');
    }
}
