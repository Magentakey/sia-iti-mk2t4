<?php

namespace App\Http\Controllers;

use App\Mail\ResetPasswordMail;
use App\Models\PasswordReset;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Sessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Lupa dan reset password (S-03): token acak sekali pakai, 30 menit, hanya hash disimpan. */
class PasswordResetController extends Controller
{
    private const SAMA = 'Jika email terdaftar, tautan reset password sudah dikirim.';

    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $email = Str::lower($data['email']);

        // Batas per email supaya satu akun tidak dibanjiri email. Tetap membalas sama (tidak membocorkan).
        $key = 'forgot:'.sha1($email);
        if (RateLimiter::tooManyAttempts($key, config('session_tokens.reset_requests_per_hour'))) {
            return ApiResponse::success(null, self::SAMA);
        }
        RateLimiter::hit($key, 3600);

        $user = User::whereRaw('lower(email) = ?', [$email])->where('status', 'aktif')->first();

        if ($user) {
            $ttl = (int) config('session_tokens.reset_ttl_minutes');
            $plain = Str::random(64);

            // Permintaan baru membatalkan tautan lama yang belum dipakai.
            PasswordReset::where('user_id', $user->id)->whereNull('used_at')->delete();
            PasswordReset::create([
                'user_id' => $user->id,
                'token_hash' => Sessions::hash($plain),
                'expires_at' => now()->addMinutes($ttl),
                'ip_address' => $request->ip(),
            ]);

            Mail::to($user->email)->send(new ResetPasswordMail(
                config('session_tokens.frontend_url').'/reset-password?token='.$plain,
                $ttl,
            ));

            Audit::record('auth.password_reset_requested', actor: $user, request: $request, objectType: 'user', objectId: $user->id);
        }

        return ApiResponse::success(null, self::SAMA);
    }

    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'passwordConfirmation' => ['required', 'same:password'],
        ]);

        $row = PasswordReset::where('token_hash', Sessions::hash($data['token']))->first();
        $user = $row && ! $row->used_at && $row->expires_at->isFuture() ? User::find($row->user_id) : null;

        if (! $user || $user->status !== 'aktif') {
            Audit::record('auth.password_reset_failed', request: $request, reason: 'token tidak valid atau kedaluwarsa');
            throw ValidationException::withMessages(['token' => 'Tautan tidak valid atau sudah kedaluwarsa. Minta tautan baru.']);
        }

        $user->update(['password' => $data['password']]);
        PasswordReset::where('user_id', $user->id)->update(['used_at' => now()]);
        // Semua sesi lama dicabut: pemilik akun yang sah menang atas siapa pun yang memegang sesi lama.
        Sessions::revokeAll($user);

        Audit::record('auth.password_reset_completed', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

        return ApiResponse::success(null, 'Password diperbarui. Silakan masuk.');
    }
}
