<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\LoginCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/** Langkah kedua login: kode 6 digit dari email. Publik karena belum ada sesi; dikunci oleh tantangan acak dan batas percobaan per akun. */
class LoginVerificationController extends Controller
{
    private const USER_MAX_FAILURES = 10;

    private const USER_DECAY = 300;

    public function verify(Request $request): JsonResponse
    {
        $input = $request->validate(['challenge' => ['required', 'string', 'max:100'], 'code' => ['required', 'string', 'max:20']]);
        [$user, $error] = $this->resolve($input['challenge']);
        if ($error) {
            return $error;
        }

        if (! LoginCode::check($input['challenge'], $input['code'])) {
            RateLimiter::hit($this->userKey($user), self::USER_DECAY);
            LoginCode::failAttempt($input['challenge']);
            Audit::record('auth.login_code_failed', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

            return ApiResponse::error('Kode salah atau sudah kedaluwarsa.', 422, 'invalid_code');
        }

        LoginCode::consume($input['challenge']);
        RateLimiter::clear($this->userKey($user));

        return AuthController::startSession($user, $request);
    }

    public function resend(Request $request): JsonResponse
    {
        $input = $request->validate(['challenge' => ['required', 'string', 'max:100']]);
        [$user, $error] = $this->resolve($input['challenge']);
        if ($error) {
            return $error;
        }
        try {
            $res = LoginCode::resend($input['challenge']);
        } catch (\Throwable $e) {
            Log::warning('auth.login_code_mail_failed', ['userId' => $user->id, 'error' => $e->getMessage()]);

            return ApiResponse::error('Email kode verifikasi gagal dikirim. Coba lagi nanti.', 503, 'mail_failed');
        }
        if ($res === false) {
            return ApiResponse::error('Tunggu sebentar sebelum meminta kode lagi (maksimal 3 kali).', 429, 'resend_limited');
        }
        if ($res === null) {
            return ApiResponse::error('Sesi verifikasi berakhir. Masuk ulang dengan password.', 401, 'challenge_expired');
        }
        Audit::record('auth.login_code_resent', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

        return ApiResponse::success($res, 'Kode baru dikirim ke email.');
    }

    /** @return array{0: ?User, 1: ?JsonResponse} */
    private function resolve(string $token): array
    {
        $c = LoginCode::challenge($token);
        $user = $c ? User::find($c['userId']) : null;
        if ($user === null || $user->status !== 'aktif') {
            return [null, ApiResponse::error('Sesi verifikasi berakhir. Masuk ulang dengan password.', 401, 'challenge_expired')];
        }
        if (RateLimiter::tooManyAttempts($this->userKey($user), self::USER_MAX_FAILURES)) {
            $wait = RateLimiter::availableIn($this->userKey($user));

            return [null, ApiResponse::error('Terlalu banyak percobaan. Coba lagi beberapa saat lagi.', 429, 'too_many_attempts', ['retryAfter' => $wait])->header('Retry-After', (string) $wait)];
        }

        return [$user, null];
    }

    private function userKey(User $user): string
    {
        return 'login-code-user:'.$user->id;
    }
}
