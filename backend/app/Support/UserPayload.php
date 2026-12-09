<?php

namespace App\Support;

use App\Models\User;

/** Bentuk data akun di respons: daftar field eksplisit, bukan serialisasi model (I-03). */
class UserPayload
{
    public static function make(User $user): array
    {
        return [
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
    }
}
