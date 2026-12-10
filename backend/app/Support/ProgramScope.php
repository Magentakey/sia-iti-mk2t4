<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Pembatasan prodi (STRIDE I-02).
 * Tulis: Staf Prodi hanya mengelola objek milik prodinya sendiri. Staf Akademik dan Admin lintas prodi.
 * Objek dengan prodi kosong (mata kuliah umum) hanya untuk lintas prodi.
 * Baca (kurikulum): Staf Prodi, Dosen, dan Mahasiswa hanya melihat prodinya sendiri (dari `study_program_id`
 * akunnya); Staf Akademik, Admin, dan Pimpinan lintas prodi.
 * Aturan ini ada di server; frontend hanya menyembunyikan tampilan.
 */
class ProgramScope
{
    public static function isProdiStaff(User $user): bool
    {
        return $user->role === Role::StafProdi;
    }

    /** Role yang bacanya terikat pada prodi akunnya sendiri. */
    public static function isProgramBound(User $user): bool
    {
        return in_array($user->role, [Role::StafProdi, Role::Dosen, Role::Mahasiswa], true);
    }

    /** Bolehkah $user mengelola objek milik $programId (null = umum)? */
    public static function canManage(User $user, ?string $programId): bool
    {
        if (! self::isProdiStaff($user)) {
            return true;
        }

        return $user->study_program_id !== null && $programId === $user->study_program_id;
    }

    /** Untuk objek yang sudah ada: di luar cakupan dijawab 404, sama seperti tidak ada. */
    public static function hideUnlessManageable(User $user, ?string $programId): void
    {
        if (! self::canManage($user, $programId)) {
            throw new ModelNotFoundException;
        }
    }

    /** Bolehkah $user membaca objek milik $programId? Role terikat prodi hanya prodinya sendiri. */
    public static function canRead(User $user, ?string $programId): bool
    {
        if (! self::isProgramBound($user)) {
            return true;
        }

        return $user->study_program_id !== null && $programId === $user->study_program_id;
    }

    /** Untuk objek yang sudah ada: di luar cakupan baca dijawab 404, sama seperti tidak ada. */
    public static function hideUnlessReadable(User $user, ?string $programId): void
    {
        if (! self::canRead($user, $programId)) {
            throw new ModelNotFoundException;
        }
    }

    /**
     * Daftar untuk role terikat prodi (Staf Prodi, Dosen, Mahasiswa) hanya memuat prodinya sendiri; tanpa prodi,
     * tidak melihat apa pun. Role lain tidak dibatasi. Dipakai di sumber yang bacanya dibatasi per prodi (kurikulum).
     */
    public static function limitToOwn(User $user, Builder $query, string $column = 'study_program_id'): Builder
    {
        if (! self::isProgramBound($user)) {
            return $query;
        }

        return $user->study_program_id === null
            ? $query->whereRaw('1 = 0')
            : $query->where($column, $user->study_program_id);
    }

    /**
     * Prodi untuk objek baru. Staf Prodi selalu prodinya sendiri: bila meminta prodi lain (atau umum), ditolak 403.
     * Role lain memakai $requested (boleh null bila $allowNull).
     */
    public static function forCreate(User $user, bool $hasRequested, ?string $requested): ?string
    {
        if (! self::isProdiStaff($user)) {
            return $requested;
        }

        if ($user->study_program_id === null || ($hasRequested && $requested !== $user->study_program_id)) {
            throw new AuthorizationException;
        }

        return $user->study_program_id;
    }
}
