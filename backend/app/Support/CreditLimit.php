<?php

namespace App\Support;

use App\Models\User;

/**
 * Batas SKS per semester dari IPK di server (T-01): IPK minimal 3,00 boleh 24 SKS, selain itu (termasuk belum punya
 * nilai) 19 SKS. Override Staf Akademik, bila nanti dibangun, tidak pernah melewati CEILING. Nilai tidak datang dari klien.
 * Ambang IPK 3,00 adalah asumsi umum dan perlu disetujui tim.
 */
class CreditLimit
{
    public const DEFAULT = 19;

    public const EXTENDED = 24;

    public const CEILING = 24;

    public const EXTENDED_MIN_GPA = 3.0;

    public static function for(User $student): int
    {
        $gpa = Transcript::gpa($student->id);

        return min($gpa !== null && $gpa >= self::EXTENDED_MIN_GPA ? self::EXTENDED : self::DEFAULT, self::CEILING);
    }
}
