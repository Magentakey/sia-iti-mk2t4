<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Izin mahasiswa berpresensi kurang untuk tetap mengikuti UTS atau UAS satu kelas. */
class ExamExemption extends Model
{
    use HasUlids;

    protected $fillable = ['class_id', 'student_id', 'kind', 'reason', 'granted_by'];

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
