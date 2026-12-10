<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Sessions;
use App\Support\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Verifikasi dua langkah (TOTP). Langkah login: /auth/2fa/*; pengelolaan akun sendiri: /me/2fa. */
class TwoFactorController extends Controller
{
    private const USER_MAX_FAILURES = 10;

    private const USER_DECAY = 300;

    /** Langkah kedua login untuk akun yang sudah punya authenticator: kode 6 digit atau kode pemulihan. */
    public function verify(Request $request): JsonResponse
    {
        $input = $request->validate([
            'challenge' => ['required', 'string', 'max:100'],
            'code' => ['required_without:recoveryCode', 'nullable', 'string', 'max:20'],
            'recoveryCode' => ['required_without:code', 'nullable', 'string', 'max:30'],
        ]);
        [$user, $locked] = $this->resolve($request, $input['challenge'], TwoFactor::REQUIRED);
        if ($locked) {
            return $locked;
        }

        $viaRecovery = ! empty($input['recoveryCode']);
        $ok = $viaRecovery ? TwoFactor::checkRecovery($user, $input['recoveryCode']) : TwoFactor::checkCode($user, (string) $input['code']);
        if (! $ok) {
            return $this->failed($request, $user, $input['challenge']);
        }

        TwoFactor::consume($input['challenge']);
        RateLimiter::clear($this->userKey($user));
        if ($viaRecovery) {
            Audit::record('auth.2fa_recovery_used', actor: $user, request: $request, objectType: 'user', objectId: $user->id, new: ['remaining' => count($user->two_factor_recovery ?? [])]);
        }

        return AuthController::startSession($user, $request, $viaRecovery ? ['recoveryRemaining' => count($user->two_factor_recovery ?? [])] : []);
    }

    /** Akun belum punya authenticator: buat rahasia dan alamat otpauth (untuk QR). Bisa diulang sebelum dikonfirmasi. */
    public function setup(Request $request): JsonResponse
    {
        $input = $request->validate(['challenge' => ['required', 'string', 'max:100']]);
        [$user, $locked] = $this->resolve($request, $input['challenge'], TwoFactor::SETUP);
        if ($locked) {
            return $locked;
        }

        return ApiResponse::success(TwoFactor::beginSetup($user), 'Pindai QR dengan Google Authenticator, lalu masukkan kodenya.');
    }

    /** Konfirmasi kode pertama: aktifkan, beri kode pemulihan (tampil sekali), dan mulai sesi. */
    public function enable(Request $request): JsonResponse
    {
        $input = $request->validate(['challenge' => ['required', 'string', 'max:100'], 'code' => ['required', 'string', 'max:20']]);
        [$user, $locked] = $this->resolve($request, $input['challenge'], TwoFactor::SETUP);
        if ($locked) {
            return $locked;
        }
        if ($user->two_factor_secret === null) {
            return ApiResponse::error('Mulai pemasangan terlebih dahulu.', 409, 'setup_not_started');
        }
        if (! TwoFactor::checkCode($user, $input['code'])) {
            return $this->failed($request, $user, $input['challenge']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $codes = TwoFactor::regenerateRecovery($user);
        TwoFactor::consume($input['challenge']);
        RateLimiter::clear($this->userKey($user));
        Audit::record('auth.2fa_enabled', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

        return AuthController::startSession($user, $request, ['recoveryCodes' => $codes]);
    }

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success([
            'enabled' => TwoFactor::enabled($user),
            'confirmedAt' => $user->two_factor_confirmed_at?->toIso8601String(),
            'recoveryRemaining' => count($user->two_factor_recovery ?? []),
            'enforced' => TwoFactor::enforced(),
        ]);
    }

    /** Kode pemulihan baru (yang lama hangus). Butuh password dan kode authenticator saat ini. */
    public function regenerate(Request $request): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate(['password' => ['required', 'string', 'max:255'], 'code' => ['required', 'string', 'max:20']]);
        if (RateLimiter::tooManyAttempts($this->userKey($user), self::USER_MAX_FAILURES)) {
            return ApiResponse::error('Terlalu banyak percobaan. Coba lagi beberapa saat lagi.', 429, 'too_many_attempts');
        }
        if (! TwoFactor::enabled($user) || ! Hash::check($input['password'], $user->password) || ! TwoFactor::checkCode($user, $input['code'])) {
            RateLimiter::hit($this->userKey($user), self::USER_DECAY);
            Audit::record('auth.2fa_recovery_regen_failed', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

            return ApiResponse::error('Password atau kode salah.', 422, 'invalid_credentials');
        }

        $codes = TwoFactor::regenerateRecovery($user);
        Audit::record('auth.2fa_recovery_regenerated', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

        return ApiResponse::success(['recoveryCodes' => $codes], 'Kode pemulihan baru dibuat. Simpan di tempat aman.');
    }

    /** Admin: lepas authenticator akun lain (ponsel hilang). Akun wajib memasang ulang di login berikutnya; semua sesinya dicabut. */
    public function adminReset(Request $request, string $id): JsonResponse
    {
        $target = User::findOrFail($id);
        if ($target->id === $request->user()->id) {
            return ApiResponse::error('Tidak bisa mengatur ulang akun sendiri.', 422, 'validation_error');
        }
        $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason']);

        TwoFactor::reset($target);
        Sessions::revokeAll($target);
        Audit::record('user.2fa.reset', actor: $request->user(), request: $request, objectType: 'user', objectId: $target->id, reason: $reason);

        return ApiResponse::success(['id' => $target->id, 'twoFactorEnabled' => false], 'Verifikasi dua langkah akun diatur ulang.');
    }

    /** @return array{0: ?User, 1: ?JsonResponse} */
    private function resolve(Request $request, string $token, string $scope): array
    {
        $c = TwoFactor::challenge($token);
        $user = $c ? User::find($c['userId']) : null;
        if ($c === null || $user === null || $user->status !== 'aktif' || $c['scope'] !== $scope) {
            return [null, ApiResponse::error('Sesi verifikasi berakhir. Masuk ulang dengan password.', 401, 'challenge_expired')];
        }
        if (RateLimiter::tooManyAttempts($this->userKey($user), self::USER_MAX_FAILURES)) {
            $wait = RateLimiter::availableIn($this->userKey($user));

            return [null, ApiResponse::error('Terlalu banyak percobaan. Coba lagi beberapa saat lagi.', 429, 'too_many_attempts', ['retryAfter' => $wait])->header('Retry-After', (string) $wait)];
        }

        return [$user, null];
    }

    private function failed(Request $request, User $user, string $token): JsonResponse
    {
        RateLimiter::hit($this->userKey($user), self::USER_DECAY);
        TwoFactor::failAttempt($token);
        Audit::record('auth.2fa_failed', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

        return ApiResponse::error('Kode salah atau sudah dipakai.', 422, 'invalid_code');
    }

    private function userKey(User $user): string
    {
        return '2fa-user:'.$user->id;
    }
}
