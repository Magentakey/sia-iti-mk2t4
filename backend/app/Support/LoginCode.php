<?php

namespace App\Support;

use App\Mail\NotificationMail;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Verifikasi login lewat email. Setelah password benar server mengirim kode 6 digit ke email akun dan hanya memberi
 * "tantangan" (token acak). Sesi baru dibuat setelah kode benar. Kode disimpan sebagai hash, berlaku singkat, sekali pakai,
 * dan percobaan salah dibatasi.
 */
class LoginCode
{
    public static function enabled(): bool
    {
        return (bool) config('login_verification.enabled');
    }

    /** @return array{challenge:string,expiresIn:int,resendIn:int,emailHint:string} */
    public static function begin(User $user): array
    {
        $token = Str::random(48);
        $state = ['userId' => $user->id, 'hash' => '', 'attempts' => 0, 'resends' => 0, 'sentAt' => 0];
        self::issue($token, $state, $user);

        return self::summary($token, $user);
    }

    /** Kirim ulang kode baru (yang lama hangus). Null bila tantangan tidak ada; false bila belum boleh atau melebihi batas. */
    public static function resend(string $token): array|false|null
    {
        $c = self::challenge($token);
        $user = $c ? User::find($c['userId']) : null;
        if ($c === null || $user === null) {
            return null;
        }
        if ($c['resends'] >= (int) config('login_verification.max_resends') || time() - $c['sentAt'] < (int) config('login_verification.resend_seconds')) {
            return false;
        }
        $c['resends']++;
        self::issue($token, $c, $user);

        return self::summary($token, $user);
    }

    /** @return array{userId:string,hash:string,attempts:int,resends:int,sentAt:int}|null */
    public static function challenge(string $token): ?array
    {
        $c = Cache::get(self::key($token));

        return is_array($c) ? $c : null;
    }

    public static function check(string $token, string $code): bool
    {
        $c = self::challenge($token);
        $code = preg_replace('/\s+/', '', $code);
        if ($c === null || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return hash_equals($c['hash'], self::hash($token, $code));
    }

    public static function failAttempt(string $token): void
    {
        $c = self::challenge($token);
        if ($c === null) {
            return;
        }
        $c['attempts']++;
        if ($c['attempts'] >= (int) config('login_verification.max_attempts')) {
            self::consume($token);   // hangus: harus login ulang dengan password

            return;
        }
        Cache::put(self::key($token), $c, now()->addSeconds((int) config('login_verification.code_ttl_seconds')));
    }

    public static function consume(string $token): void
    {
        Cache::forget(self::key($token));
    }

    private static function issue(string $token, array $state, User $user): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $state['hash'] = self::hash($token, $code);
        $state['attempts'] = 0;
        $state['sentAt'] = time();
        $ttl = (int) config('login_verification.code_ttl_seconds');
        Cache::put(self::key($token), $state, now()->addSeconds($ttl));

        // Sengaja sinkron dan tanpa try/catch: gagal kirim berarti login tidak bisa dilanjutkan (ditangani pemanggil).
        Mail::to($user->email)->send(new NotificationMail(
            'Kode verifikasi login',
            "Kode verifikasi login SIA ITI Anda: {$code}\nBerlaku ".intdiv($ttl, 60).' menit dan hanya untuk satu kali login. Jangan berikan kode ini kepada siapa pun, termasuk petugas kampus. Abaikan email ini bila Anda tidak sedang login.',
        ));

        // Hanya lingkungan lokal: kode terbaca lewat `php artisan login:code {username}` supaya demo tidak perlu membuka email.
        if (app()->environment('local')) {
            Cache::put('dev-login-code:'.$user->id, $code, now()->addSeconds($ttl));
        }
    }

    private static function summary(string $token, User $user): array
    {
        return [
            'challenge' => $token,
            'expiresIn' => (int) config('login_verification.code_ttl_seconds'),
            'resendIn' => (int) config('login_verification.resend_seconds'),
            'emailHint' => self::mask((string) $user->email),
        ];
    }

    private static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 2).str_repeat('*', max(mb_strlen($name) - 2, 1)).'@'.$domain;
    }

    private static function hash(string $token, string $code): string
    {
        return hash_hmac('sha256', $code, $token.'|'.config('app.key'));
    }

    private static function key(string $token): string
    {
        return 'login-code:'.hash('sha256', $token);
    }
}
