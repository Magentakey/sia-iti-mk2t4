<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $params = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'perPage' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'action' => ['sometimes', 'string', 'max:100'],
            'userId' => ['sometimes', 'string', 'max:26'],
            'objectType' => ['sometimes', 'string', 'max:100'],
            'actor' => ['sometimes', 'string', 'max:100'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $logs = AuditLog::query()
            ->when($params['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($params['userId'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($params['objectType'] ?? null, fn ($q, $v) => $q->where('object_type', $v))
            ->when($params['actor'] ?? null, fn ($q, $v) => $q->where('actor_username', 'ilike', '%'.addcslashes($v, '%_\\').'%'))
            // Tanggal dibaca sebagai hari WIB, disimpan UTC.
            ->when($params['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v, 'Asia/Jakarta')->startOfDay()->utc()))
            ->when($params['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v, 'Asia/Jakarta')->endOfDay()->utc()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($params['perPage'] ?? 20);

        return ApiResponse::success(
            $logs->getCollection()->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'createdAt' => $l->created_at?->toIso8601String(),
                'userId' => $l->user_id,
                'actorUsername' => $l->actor_username,
                'action' => $l->action,
                'objectType' => $l->object_type,
                'objectId' => $l->object_id,
                'oldValues' => $l->old_values,
                'newValues' => $l->new_values,
                'reason' => $l->reason,
                'ipAddress' => $l->ip_address,
            ])->all(),
            'OK',
            200,
            [
                'page' => $logs->currentPage(),
                'perPage' => $logs->perPage(),
                'total' => $logs->total(),
                'totalPages' => $logs->lastPage(),
            ],
        );
    }
}
