<?php

namespace App\Support;

use App\Models\User;

/**
 * Batas SKS per semester. Aturan akhir: 19 atau 24 SKS dari riwayat IPK di server, override tidak melewati 24
 * (docs/domain.md). Riwayat nilai belum ada, jadi sementara semua mahasiswa 19 SKS. Satu pintu ini yang diganti
 * saat modul nilai jadi; pemanggil tidak perlu berubah. Nilai tidak pernah datang dari klien (T-01).
 */
class CreditLimit
{
    public const DEFAULT = 19;

    public const CEILING = 24;

    public static function for(User $student): int
    {
        return min(self::DEFAULT, self::CEILING);
    }
}
