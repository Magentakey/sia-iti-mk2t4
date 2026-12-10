<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassOffering extends Model
{
    use HasUlids;

    // `filled` sengaja tidak boleh diisi dari request: hanya dihitung server (KRS).
    protected $fillable = ['course_id', 'period_id', 'lecturer_id', 'study_program_id', 'name', 'quota'];

    protected static function booted(): void
    {
        // Pengaman: kelas selalu punya prodi. Bila tidak diisi, ikut prodi mata kuliah, lalu prodi dosen.
        static::creating(function (self $class) {
            $class->study_program_id ??= Course::whereKey($class->course_id)->value('study_program_id')
                ?? User::whereKey($class->lecturer_id)->value('study_program_id');
        });
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'period_id');
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }
}
