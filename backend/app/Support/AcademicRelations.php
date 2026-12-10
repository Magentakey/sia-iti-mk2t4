<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\AdvisorAssignment;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Kaprodi dan Dosen PA adalah relasi pada akun Dosen, dihitung server (bukan role dan bukan isi token).
 * Aturan BR-16: satu dosen tidak boleh menjadi Kaprodi sekaligus Dosen PA.
 */
class AcademicRelations
{
    public static function isKaprodi(User $user): bool
    {
        return StudyProgram::where('head_id', $user->id)->exists();
    }

    public static function activeAdvisees(User $user): int
    {
        return AdvisorAssignment::where('lecturer_id', $user->id)->whereNull('ended_at')->count();
    }

    public static function isDosenPa(User $user): bool
    {
        return self::activeAdvisees($user) > 0;
    }

    public static function of(User $user): array
    {
        $dosen = $user->role === Role::Dosen;

        return [
            'isKaprodi' => $dosen && self::isKaprodi($user),
            'isDosenPa' => $dosen && self::isDosenPa($user),
        ];
    }

    /** Id Dosen PA aktif seorang mahasiswa, atau null bila belum punya. */
    public static function advisorIdOf(string $studentId): ?string
    {
        return AdvisorAssignment::where('student_id', $studentId)->whereNull('ended_at')->value('lecturer_id');
    }

    public static function isAdvisorOf(User $lecturer, string $studentId): bool
    {
        return $lecturer->role === Role::Dosen
            && AdvisorAssignment::where('student_id', $studentId)->where('lecturer_id', $lecturer->id)->whereNull('ended_at')->exists();
    }

    /** Apakah $lecturer Kaprodi dari program studi $programId. */
    public static function isHeadOf(User $lecturer, ?string $programId): bool
    {
        return $programId !== null
            && $lecturer->role === Role::Dosen
            && StudyProgram::whereKey($programId)->where('head_id', $lecturer->id)->exists();
    }

    /** Kunci baris akun dosen supaya dua penetapan bersamaan (Kaprodi dan PA) tidak lolos BR-16. */
    public static function lock(User $lecturer): void
    {
        User::whereKey($lecturer->id)->lockForUpdate()->first();
    }

    public static function assertLecturer(?User $user, string $field): User
    {
        if (! $user || $user->role !== Role::Dosen || $user->status !== 'aktif') {
            throw ValidationException::withMessages([$field => 'Dosen aktif tidak ditemukan.']);
        }

        return $user;
    }

    public static function assertCanBeHead(User $lecturer, StudyProgram $program): void
    {
        if ($lecturer->study_program_id !== $program->id) {
            throw ValidationException::withMessages(['lecturerId' => 'Kaprodi harus dosen dari program studi ini.']);
        }
        if (self::isDosenPa($lecturer)) {
            throw ValidationException::withMessages(['lecturerId' => 'Dosen ini masih menjadi Dosen PA dan tidak bisa menjadi Kaprodi (BR-16).']);
        }
        if (StudyProgram::where('head_id', $lecturer->id)->where('id', '!=', $program->id)->exists()) {
            throw ValidationException::withMessages(['lecturerId' => 'Dosen ini sudah menjadi Kaprodi program studi lain.']);
        }
    }

    public static function assertCanAdvise(User $lecturer): void
    {
        if (self::isKaprodi($lecturer)) {
            throw ValidationException::withMessages(['lecturerId' => 'Dosen ini Kaprodi dan tidak bisa menjadi Dosen PA (BR-16).']);
        }
    }
}
