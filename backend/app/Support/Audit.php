<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class Audit
{
    /** Nama field yang nilainya tidak pernah disimpan ke log. */
    private const SENSITIVE = '/password|token|secret|otp/i';

    public static function record(
        string $action,
        ?User $actor = null,
        ?Request $request = null,
        ?string $username = null,
        ?string $objectType = null,
        ?string $objectId = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
    ): AuditLog {
        $request ??= request();

        return AuditLog::create([
            'user_id' => $actor?->id,
            'actor_username' => Str::limit($actor?->username ?? $username ?? '', 100, '') ?: null,
            'action' => $action,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'old_values' => $old === null ? null : self::redact($old),
            'new_values' => $new === null ? null : self::redact($new),
            'reason' => $reason === null ? null : Str::limit($reason, 500, ''),
            'ip_address' => $request?->ip(),
            'user_agent' => $request === null ? null : Str::limit((string) $request->userAgent(), 255, ''),
        ]);
    }

    private static function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE, $key)) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }
}
