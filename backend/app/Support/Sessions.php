<?php

namespace App\Support;

use App\Models\RefreshToken;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Sesi login (S-02): access token Sanctum + refresh token dirotasi dalam satu "rantai" (family).
 * Nama access token memuat id rantai ('access:<family>') supaya pencabutan satu rantai
 * hanya mengeluarkan satu perangkat.
 */
class Sessions
{
    private const PREFIX = 'access:';

    /** Mulai sesi (login) atau lanjutkan rantai (rotasi). Mengembalikan [access token, cookie refresh]. */
    public static function start(User $user, Request $request, ?string $familyId = null, ?CarbonInterface $familyExpires = null): array
    {
        $familyId ??= (string) Str::ulid();
        $familyExpires ??= now()->addDays(config('session_tokens.family_ttl_days'));
        $expires = now()->addDays(config('session_tokens.refresh_ttl_days'))->min($familyExpires);
        $plain = Str::random(64);

        RefreshToken::create([
            'user_id' => $user->id,
            'family_id' => $familyId,
            'token_hash' => self::hash($plain),
            'family_expires_at' => $familyExpires,
            'expires_at' => $expires,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);

        $access = $user->createToken(self::PREFIX.$familyId, ['*'], now()->addMinutes(config('session_tokens.access_ttl_minutes')));

        return [$access->plainTextToken, self::cookie($plain, $expires)];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function cookieValue(Request $request): ?string
    {
        $value = $request->cookie(config('session_tokens.cookie.name'));

        return is_string($value) && $value !== '' ? $value : null;
    }

    public static function cookie(string $value, CarbonInterface $expires): Cookie
    {
        $c = config('session_tokens.cookie');

        return new Cookie($c['name'], $value, $expires->getTimestamp(), $c['path'], null, $c['secure'], true, false, $c['same_site']);
    }

    /** Cookie kedaluwarsa: menyuruh browser menghapus refresh token. */
    public static function forgetCookie(): Cookie
    {
        $c = config('session_tokens.cookie');

        return new Cookie($c['name'], '', 1, $c['path'], null, $c['secure'], true, false, $c['same_site']);
    }

    /** Id rantai dari access token yang sedang dipakai (null bila bukan token rantai). */
    public static function currentFamily(Request $request): ?string
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken && str_starts_with($token->name, self::PREFIX)) {
            return substr($token->name, strlen(self::PREFIX));
        }

        return null;
    }

    /** Cabut satu rantai: refresh token dan access token milik rantai itu. */
    public static function revokeFamily(User $user, string $familyId): void
    {
        RefreshToken::where('user_id', $user->id)->where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $user->tokens()->where('name', self::PREFIX.$familyId)->delete();
    }

    /** Cabut semua sesi akun, kecuali satu rantai bila diberikan (sesi yang sedang dipakai). */
    public static function revokeAll(User $user, ?string $exceptFamily = null): void
    {
        $refresh = RefreshToken::where('user_id', $user->id)->whereNull('revoked_at');
        $tokens = $user->tokens();

        if ($exceptFamily !== null) {
            $refresh->where('family_id', '!=', $exceptFamily);
            $tokens->where('name', '!=', self::PREFIX.$exceptFamily);
        }

        $refresh->update(['revoked_at' => now()]);
        $tokens->delete();
    }
}
