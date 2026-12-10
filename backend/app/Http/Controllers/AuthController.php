<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\LoginCode;
use App\Support\Sessions;
use App\Support\UserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Batas percobaan login gagal per menit untuk satu kombinasi akun + IP (S-01). */
    private const MAX_FAILED_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = $this->throttleKey($data['username'], $request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILED_ATTEMPTS)) {
            $retryAfter = RateLimiter::availableIn($key);

            Log::warning('auth.login_locked', ['username' => $data['username'], 'ip' => $request->ip()]);

            return ApiResponse::error(
                'Terlalu banyak percobaan. Coba lagi beberapa saat lagi.',
                429,
                'too_many_attempts',
                ['retryAfter' => $retryAfter],
            )->header('Retry-After', (string) $retryAfter);
        }

        $user = User::where('username', $data['username'])->first();

        // Hash selalu diperiksa, juga saat akun tidak ada, supaya waktu respons seragam (S-01).
        $passwordOk = Hash::check($data['password'], $user?->password ?? $this->dummyHash());

        if (! $user || ! $passwordOk || $user->status !== 'aktif') {
            RateLimiter::hit($key, self::DECAY_SECONDS);

            Audit::record('auth.login_failed', actor: $user, request: $request, username: $data['username']);

            if (RateLimiter::attempts($key) >= self::MAX_FAILED_ATTEMPTS) {
                Audit::record('auth.account_locked', actor: $user, request: $request, username: $data['username']);
            }

            return ApiResponse::error('Username atau password salah.', 401, 'invalid_credentials');
        }

        RateLimiter::clear($key);

        // Verifikasi email: setelah password benar, klien hanya mendapat tantangan. Sesi baru dibuat setelah kode benar.
        if (LoginCode::enabled()) {
            if (blank($user->email)) {
                return ApiResponse::error('Akun ini belum punya email untuk verifikasi login. Hubungi Admin.', 403, 'no_email');
            }
            try {
                $challenge = LoginCode::begin($user);
            } catch (\Throwable $e) {
                Log::warning('auth.login_code_mail_failed', ['userId' => $user->id, 'error' => $e->getMessage()]);

                return ApiResponse::error('Email kode verifikasi gagal dikirim. Coba lagi nanti.', 503, 'mail_failed');
            }
            Audit::record('auth.login_code_sent', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

            return ApiResponse::success(['emailVerification' => true] + $challenge, 'Kode verifikasi dikirim ke email Anda.');
        }

        return self::startSession($user, $request);
    }

    /** Sesi penuh (access token + cookie refresh) setelah semua langkah login lolos. */
    public static function startSession(User $user, Request $request, array $extra = []): JsonResponse
    {
        Audit::record('auth.login_success', actor: $user, request: $request);

        [$access, $cookie] = Sessions::start($user, $request);

        return ApiResponse::success([
            'accessToken' => $access,
            'tokenType' => 'Bearer',
            'expiresIn' => config('session_tokens.access_ttl_minutes') * 60,
            'user' => UserPayload::make($user, true),
        ] + $extra, 'Login berhasil.')->withCookie($cookie);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(UserPayload::make($request->user(), true));
    }

    /**
     * Ubah kontak atau ganti password sendiri. Hanya field yang diizinkan kontrak
     * (phone, currentPassword, newPassword) yang dibaca; role, status, prodi, username diabaikan (E-02).
     */
    public function updateMe(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9+ -]{5,20}$/'],
            'currentPassword' => ['required_with:newPassword', 'string', 'max:255'],
            'newPassword' => ['sometimes', 'string', 'min:8', 'max:255'],
        ]);

        if (isset($data['newPassword'])) {
            if (! Hash::check($data['currentPassword'], $user->password)) {
                Audit::record('auth.password_change_failed', actor: $user, request: $request);

                throw ValidationException::withMessages(['currentPassword' => 'Password saat ini salah.']);
            }
            if ($data['newPassword'] === $data['currentPassword']) {
                throw ValidationException::withMessages(['newPassword' => 'Password baru harus berbeda.']);
            }
        }

        $changes = [];
        if (array_key_exists('phone', $data)) {
            $changes['phone'] = $data['phone'];
        }
        if (isset($data['newPassword'])) {
            $changes['password'] = $data['newPassword'];
        }

        if ($changes !== []) {
            $old = ['phone' => $user->phone];
            $user->update($changes);

            if (isset($data['newPassword'])) {
                // Sesi lain dicabut (access dan refresh); sesi yang dipakai sekarang tetap berjalan.
                Sessions::revokeAll($user, Sessions::currentFamily($request));
                Audit::record('auth.password_changed', actor: $user, request: $request, objectType: 'user', objectId: $user->id);
            }

            if (array_key_exists('phone', $data)) {
                Audit::record('profile.update', actor: $user, request: $request, objectType: 'user', objectId: $user->id, old: $old, new: ['phone' => $user->phone]);
            }
        }

        return ApiResponse::success(UserPayload::make($user->refresh(), true), 'Profil diperbarui.');
    }

    private function throttleKey(string $username, ?string $ip): string
    {
        return 'login:'.sha1(Str::lower($username).'|'.$ip);
    }

    /** Hash tiruan dengan biaya yang sama seperti hash asli; dibuat sekali per proses. */
    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }
}
