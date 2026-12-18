<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassOffering extends Model
{
    use HasUlids;

    // `filled` sengaja tidak boleh diisi dari request: hanya dihitung server (KRS).
    protected $fillable = ['course_id', 'period_id', 'lecturer_id', 'study_program_id', 'is_joint', 'name', 'quota'];

    protected static function booted(): void
    {
        // Pengaman: kelas selalu punya prodi. Bila tidak diisi, ikut prodi mata kuliah, lalu prodi dosen.
        static::creating(function (self $class) {
            if ($class->is_joint) {
                return;
            }
            $class->study_program_id ??= Course::whereKey($class->course_id)->value('study_program_id')
                ?? User::whereKey($class->lecturer_id)->value('study_program_id');
        });
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    /** Prodi peserta kelas gabungan (kosong untuk kelas biasa). */
    public function participantPrograms(): BelongsToMany
    {
        return $this->belongsToMany(StudyProgram::class, 'class_offering_programs', 'class_id', 'study_program_id');
    }

    /** Kelas biasa: prodi kelas. Kelas gabungan: salah satu prodi peserta. */
    public function isOpenTo(?string $programId): bool
    {
        if ($programId === null) {
            return false;
        }
        if (! $this->is_joint) {
            return $this->study_program_id === $programId;
        }

        return $this->relationLoaded('participantPrograms')
            ? $this->participantPrograms->contains('id', $programId)
            : $this->participantPrograms()->where('study_programs.id', $programId)->exists();
    }

    /** Di luar cakupan dijawab 404, sama seperti tidak ada. */
    public function hideUnlessOpenTo(?string $programId): void
    {
        if (! $this->isOpenTo($programId)) {
            throw new ModelNotFoundException;
        }
    }

    /** Kelas yang boleh dipilih mahasiswa prodi $programId: kelas prodinya dan kelas gabungan yang mengikutsertakannya. */
    public function scopeOpenToProgram(Builder $query, ?string $programId): Builder
    {
        if ($programId === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn (Builder $q) => $q->where('study_program_id', $programId)
            ->orWhereHas('participantPrograms', fn ($s) => $s->where('study_programs.id', $programId)));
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

    protected function casts(): array
    {
        return ['grades_locked_at' => 'datetime', 'is_joint' => 'boolean'];
    }

    public function gradeComponents(): HasMany
    {
        return $this->hasMany(GradeComponent::class, 'class_id')->orderBy('position');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'grades_locked_by');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class, 'class_id')->orderBy('day')->orderBy('start_minute');
    }
}
