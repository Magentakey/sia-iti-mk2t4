<?php

namespace App\Support;

use App\Models\ClassMeeting;

/**
 * Token QR presensi tanpa tabel: "{pertemuan}.{jendela}.{tanda tangan}". Jendela berganti tiap INTERVAL detik dan
 * ditandatangani HMAC dengan APP_KEY. Token dianggap berlaku selama GRACE jendela sebelumnya, supaya jeda scan dan
 * jaringan tidak membuat QR yang baru dipindai langsung ditolak.
 */
class AttendanceQr
{
    public const INTERVAL = 5;

    public const GRACE = 12;

    public static function make(string $meetingId, ?int $window = null): string
    {
        $window ??= self::window();

        return $meetingId.'.'.$window.'.'.self::sign($meetingId, $window);
    }

    /** ID pertemuan bila token sah dan belum kedaluwarsa, selain itu null. */
    public static function meetingId(string $token): ?string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || ! ctype_digit($parts[1])) {
            return null;
        }
        [$id, $window, $sig] = $parts;
        $window = (int) $window;
        if (! hash_equals(self::sign($id, $window), $sig)) {
            return null;
        }
        $age = self::window() - $window;

        return $age >= 0 && $age <= self::GRACE ? $id : null;
    }

    private static function window(): int
    {
        return intdiv(ClassMeeting::now()->getTimestamp(), self::INTERVAL);
    }

    private static function sign(string $id, int $window): string
    {
        return substr(hash_hmac('sha256', $id.'.'.$window, (string) config('app.key')), 0, 24);
    }
}
