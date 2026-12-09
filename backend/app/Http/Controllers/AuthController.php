<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    /** Batas percobaan login gagal per menit untuk satu kombinasi akun + IP (S-01). */
    private const MAX_FAILED_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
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

            Log::warning('auth.login_failed', ['username' => $data['username'], 'ip' => $request->ip()]);

            return ApiResponse::error('Username atau password salah.', 401, 'invalid_credentials');
        }

        RateLimiter::clear($key);

        $token = $user->createToken('access', ['*'], now()->addMinutes(15));

        return ApiResponse::success([
            'accessToken' => $token->plainTextToken,
            'tokenType' => 'Bearer',
            'expiresIn' => 900,
            'user' => $this->userData($user),
        ], 'Login berhasil.');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($this->userData($request->user()));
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

    private function userData(User $user): array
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
