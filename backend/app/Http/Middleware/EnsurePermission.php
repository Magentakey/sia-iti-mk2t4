<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian: ->middleware('permission:audit.read'). Default tolak (E-01):
 * izin yang tidak ada di config/permissions.php ditolak untuk semua role.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        // Jangan pakai config("permissions.$permission"): titik pada nama izin dibaca sebagai level bersarang.
        $allowed = (config('permissions', []))[$permission] ?? null;

        if (! $user || ! is_array($allowed) || ! in_array($user->role->value, $allowed, true)) {
            if ($user) {
                Audit::record('authz.denied', actor: $user, request: $request, reason: $permission);
            }

            return ApiResponse::error('Anda tidak memiliki akses ke sumber daya ini.', 403, 'forbidden');
        }

        return $next($request);
    }
}
