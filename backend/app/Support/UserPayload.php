<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\StudyProgram;
use App\Models\User;

/** Bentuk data akun di respons: daftar field eksplisit, bukan serialisasi model (I-03). */
class UserPayload
{
    /** $relations: tambahkan relasi Kaprodi/Dosen PA (dihitung server, 2 kueri); hanya untuk respons satu akun. */
    public static function make(User $user, bool $relations = false): array
    {
        $payload = [
            'id' => $user->id,
            'username' => $user->username,
            'name' => $user->name,
            'role' => $user->role->value,
            'identityNumber' => $user->identity_number,
            'email' => $user->email,
            'googleEmail' => $user->google_email,
            'phone' => $user->phone,
            'photoUrl' => $user->photo_path ? '/api/v1/me/photo' : null,
            'entryYear' => $user->entry_year,
            'studyProgramId' => $user->study_program_id,
            'status' => $user->status,
        ];

        if (! $relations) {
            return $payload;
        }

        // Data pelengkap profil, dihitung server: prodi dan Dosen PA aktif (untuk Mahasiswa).
        $program = $user->study_program_id ? StudyProgram::find($user->study_program_id, ['code', 'name']) : null;
        $advisorId = $user->role === Role::Mahasiswa ? AcademicRelations::advisorIdOf($user->id) : null;

        return $payload + [
            'studyProgram' => $program ? ['code' => $program->code, 'name' => $program->name] : null,
            'advisorName' => $advisorId ? User::whereKey($advisorId)->value('name') : null,
            'relations' => AcademicRelations::of($user),
        ];
    }
}
