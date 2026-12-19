<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aturan minimal poin SKKM. Cakupan: angkatan dan atau prodi; kosong berarti semua. Untuk satu mahasiswa dipakai aturan
 * paling spesifik: angkatan + prodi, lalu angkatan, lalu prodi, lalu default (keduanya kosong).
 */
class SkkmRule extends Model
{
    use HasUlids;

    protected $fillable = ['entry_year', 'study_program_id', 'min_points', 'note', 'updated_by'];

    protected function casts(): array
    {
        return ['entry_year' => 'integer', 'min_points' => 'integer'];
    }

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Aturan yang berlaku untuk mahasiswa ini, atau null bila belum ada yang cocok. */
    public static function match(User $student): ?self
    {
        return self::query()
            ->where(fn ($q) => $q->whereNull('entry_year')->when($student->entry_year, fn ($w) => $w->orWhere('entry_year', $student->entry_year)))
            ->where(fn ($q) => $q->whereNull('study_program_id')->when($student->study_program_id, fn ($w) => $w->orWhere('study_program_id', $student->study_program_id)))
            ->get()
            ->sortByDesc(fn (self $r) => ($r->entry_year !== null ? 2 : 0) + ($r->study_program_id !== null ? 1 : 0))
            ->first();
    }

    /** Minimal poin untuk mahasiswa ini; `$fallback` dipakai bila tidak ada aturan yang cocok. */
    public static function minFor(User $student, int $fallback): int
    {
        return self::match($student)?->min_points ?? $fallback;
    }
}
