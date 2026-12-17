<?php

namespace App\Support;

/** Aturan bawaan durasi kuliah: 1 SKS = 50 menit. Hanya nilai awal; jam selesai tetap boleh diubah bebas. */
class ClassDuration
{
    public const MINUTES_PER_CREDIT = 50;

    /** Durasi bawaan dalam menit; SKS kosong atau di bawah 1 dihitung 1 SKS. */
    public static function minutes(?int $credits): int
    {
        return max(1, (int) $credits) * self::MINUTES_PER_CREDIT;
    }
}
