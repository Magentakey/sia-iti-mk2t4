<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Verifikasi dua langkah. Sesi (access + refresh token) baru dibuat setelah kode kedua benar, jadi kewajibannya
 * ditegakkan di server: setelah password benar, klien hanya menerima "tantangan" berumur pendek.
 */
class TwoFactor
{
    public const REQUIRED = 'required';   // akun sudah punya authenticator: minta kode

    public const SETUP = 'setup';         // akun belum punya: wajib pasang dulu

    public static function enforced(): bool
    {
        return (bool) config('two_factor.enforced');
    }

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    /** Apakah login akun ini harus lewat langkah kedua (wajib untuk semua, atau sudah diaktifkan sukarela). */
    public static function needed(User $user): bool
    {
        return self::enforced() || self::enabled($user);
    }

    public static function issueChallenge(User $user): array
    {
        $token = Str::random(48);
        $scope = self::enabled($user) ? self::REQUIRED : self::SETUP;
        Cache::put(self::cacheKey($token), ['userId' => $user->id, 'scope' => $scope, 'attempts' => 0], now()->addSeconds(config('two_factor.challenge_ttl_seconds')));

        return ['challenge' => $token, 'scope' => $scope, 'expiresIn' => (int) config('two_factor.challenge_ttl_seconds')];
    }

    /** @return array{userId:string,scope:string,attempts:int}|null */
    public static function challenge(string $token): ?array
    {
        $c = Cache::get(self::cacheKey($token));

        return is_array($c) ? $c : null;
    }

    public static function failAttempt(string $token): void
    {
        $c = self::challenge($token);
        if ($c === null) {
            return;
        }
        $c['attempts']++;
        if ($c['attempts'] >= (int) config('two_factor.max_attempts')) {
            Cache::forget(self::cacheKey($token));   // tantangan hangus: harus login ulang dengan password

            return;
        }
        Cache::put(self::cacheKey($token), $c, now()->addSeconds(config('two_factor.challenge_ttl_seconds')));
    }

    public static function consume(string $token): void
    {
        Cache::forget(self::cacheKey($token));
    }

    /** Mulai pemasangan: rahasia baru tersimpan tetapi belum aktif sampai kode pertama benar. */
    public static function beginSetup(User $user): array
    {
        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null, 'two_factor_recovery' => null])->save();

        return [
            'secret' => $secret,
            'otpauthUri' => Totp::uri($secret, $user->email ?: $user->username, (string) config('two_factor.issuer')),
        ];
    }

    /** Kode authenticator yang benar dan belum dipakai; mencatat langkahnya. */
    public static function checkCode(User $user, string $code): bool
    {
        if ($user->two_factor_secret === null) {
            return false;
        }
        $step = Totp::verify($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    /** Kode pemulihan sekali pakai (format xxxxx-xxxxx, huruf besar/kecil dan tanda hubung bebas). */
    public static function checkRecovery(User $user, string $code): bool
    {
        $hashes = $user->two_factor_recovery ?? [];
        $hash = self::hashRecovery($code);
        foreach ($hashes as $i => $h) {
            if (hash_equals($h, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    /** @return array<int,string> kode baru (tampil sekali); yang lama hangus */
    public static function regenerateRecovery(User $user): array
    {
        $codes = [];
        for ($i = 0; $i < (int) config('two_factor.recovery_codes'); $i++) {
            $raw = strtolower(bin2hex(random_bytes(5)));
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }
        $user->forceFill(['two_factor_recovery' => array_map(fn ($c) => self::hashRecovery($c), $codes)])->save();

        return $codes;
    }

    public static function reset(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }

    private static function hashRecovery(string $code): string
    {
        return hash('sha256', Str::lower(str_replace(['-', ' '], '', $code)));
    }

    private static function cacheKey(string $token): string
    {
        return '2fa:challenge:'.hash('sha256', $token);
    }
}
