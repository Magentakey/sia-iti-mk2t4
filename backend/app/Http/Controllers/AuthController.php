<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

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

        Audit::record('auth.login_success', actor: $user, request: $request);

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
                // Sesi lain dicabut; sesi yang dipakai sekarang tetap berjalan.
                $current = $user->currentAccessToken();
                $tokens = $user->tokens();
                if ($current instanceof PersonalAccessToken) {
                    $tokens->where('id', '!=', $current->id);
                }
                $tokens->delete();
                Audit::record('auth.password_changed', actor: $user, request: $request, objectType: 'user', objectId: $user->id);
            }

            if (array_key_exists('phone', $data)) {
                Audit::record('profile.update', actor: $user, request: $request, objectType: 'user', objectId: $user->id, old: $old, new: ['phone' => $user->phone]);
            }
        }

        return ApiResponse::success($this->userData($user->refresh()), 'Profil diperbarui.');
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
