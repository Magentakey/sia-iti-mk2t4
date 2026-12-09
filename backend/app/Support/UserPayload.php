<?php

namespace App\Support;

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
            'photoUrl' => $user->photo_path,
            'studyProgramId' => $user->study_program_id,
            'status' => $user->status,
        ];

        return $relations ? $payload + ['relations' => AcademicRelations::of($user)] : $payload;
    }
}
