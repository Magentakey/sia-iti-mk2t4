<?php

namespace App\Http\Controllers;

use App\Models\RefreshToken;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Sessions;
use App\Support\TwoFactor;
use App\Support\UserPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Refresh token dan logout (S-02). */
class SessionController extends Controller
{
    public function refresh(Request $request): JsonResponse
    {
        if ($denied = $this->checkOrigin($request)) {
            return $denied;
        }

        $plain = Sessions::cookieValue($request);
        $row = $plain ? RefreshToken::where('token_hash', Sessions::hash($plain))->first() : null;

        if (! $row || $row->revoked_at || $row->expires_at->isPast()) {
            return $this->ended();
        }

        $user = User::find($row->user_id);

        // Token lama dipakai lagi. Dalam jeda singkat dianggap permintaan ganda yang sah (dua tab):
        // tolak tanpa mencabut dan tanpa menghapus cookie baru. Di luar jeda dianggap token dicuri: cabut seluruh rantai.
        if ($row->used_at) {
            if ($row->used_at->gt(now()->subSeconds(config('session_tokens.reuse_grace_seconds')))) {
                return ApiResponse::error('Sesi sedang diperbarui. Coba lagi.', 401, 'unauthenticated');
            }

            if ($user) {
                Sessions::revokeFamily($user, $row->family_id);
                Audit::record('auth.refresh_reuse_detected', actor: $user, request: $request, objectType: 'user', objectId: $user->id);
            }

            return $this->ended();
        }

        if (! $user || $user->status !== 'aktif') {
            if ($user) {
                Sessions::revokeFamily($user, $row->family_id);
            }

            return $this->ended();
        }

        // Verifikasi dua langkah wajib: sesi lama dari sebelum akun memasangnya tidak boleh diperpanjang.
        if (TwoFactor::enforced() && ! TwoFactor::enabled($user)) {
            Sessions::revokeFamily($user, $row->family_id);

            return $this->ended();
        }

        // Klaim atomik: hanya satu permintaan yang bisa memakai token ini.
        $claimed = RefreshToken::where('id', $row->id)->whereNull('used_at')->whereNull('revoked_at')->update(['used_at' => now()]);

        if ($claimed === 0) {
            return ApiResponse::error('Sesi sedang diperbarui. Coba lagi.', 401, 'unauthenticated');
        }

        // Access token lama di rantai ini diganti yang baru.
        $user->tokens()->where('name', 'access:'.$row->family_id)->delete();

        [$access, $cookie] = Sessions::start($user, $request, $row->family_id, $row->family_expires_at);

        return ApiResponse::success([
            'accessToken' => $access,
            'tokenType' => 'Bearer',
            'expiresIn' => config('session_tokens.access_ttl_minutes') * 60,
            'user' => UserPayload::make($user, true),
        ], 'Sesi diperbarui.')->withCookie($cookie);
    }

    /** Keluar dari perangkat ini. Cukup cookie (access token boleh sudah kedaluwarsa); selalu 200. */
    public function logout(Request $request): JsonResponse
    {
        if ($denied = $this->checkOrigin($request)) {
            return $denied;
        }

        $plain = Sessions::cookieValue($request);
        $row = $plain ? RefreshToken::where('token_hash', Sessions::hash($plain))->first() : null;

        if ($row && ($user = User::find($row->user_id))) {
            Sessions::revokeFamily($user, $row->family_id);
            Audit::record('auth.logout', actor: $user, request: $request, objectType: 'user', objectId: $user->id);
        }

        return ApiResponse::success(null, 'Berhasil keluar.')->withCookie(Sessions::forgetCookie());
    }

    /** Keluar dari semua perangkat. */
    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();

        Sessions::revokeAll($user);
        Audit::record('auth.logout_all', actor: $user, request: $request, objectType: 'user', objectId: $user->id);

        return ApiResponse::success(null, 'Keluar dari semua perangkat.')->withCookie(Sessions::forgetCookie());
    }

    private function ended(): JsonResponse
    {
        return ApiResponse::error('Sesi berakhir. Silakan login ulang.', 401, 'unauthenticated')->withCookie(Sessions::forgetCookie());
    }

    /** Cookie ikut terkirim otomatis oleh browser, jadi asal permintaan diperiksa (lapisan tambahan di samping SameSite). */
    private function checkOrigin(Request $request): ?JsonResponse
    {
        $origin = $request->headers->get('Origin');

        if ($origin !== null && ! in_array($origin, config('cors.allowed_origins', []), true)) {
            return ApiResponse::error('Asal permintaan tidak diizinkan.', 403, 'forbidden');
        }

        return null;
    }
}
