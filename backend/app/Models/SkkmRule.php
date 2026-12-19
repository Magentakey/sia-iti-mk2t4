<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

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
        return self::pick(self::query()->get(), $student);
    }

    /** Pilih aturan paling spesifik dari kumpulan `$rules` yang sudah dimuat (dipakai rekap agar tanpa query per mahasiswa). */
    public static function pick(Collection $rules, User $student): ?self
    {
        return $rules
            ->filter(fn (self $r) => ($r->entry_year === null || $r->entry_year === (int) $student->entry_year)
                && ($r->study_program_id === null || $r->study_program_id === $student->study_program_id))
            ->sortByDesc(fn (self $r) => ($r->entry_year !== null ? 2 : 0) + ($r->study_program_id !== null ? 1 : 0))
            ->first();
    }

    /** Minimal poin untuk mahasiswa ini; `$fallback` dipakai bila tidak ada aturan yang cocok. */
    public static function minFor(User $student, int $fallback): int
    {
        return self::match($student)?->min_points ?? $fallback;
    }
}
