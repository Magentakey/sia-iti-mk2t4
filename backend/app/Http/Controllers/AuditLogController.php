<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\ApiResponse;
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
        ]);

        $logs = AuditLog::query()
            ->when($params['action'] ?? null, fn ($q, $v) => $q->where('action', $v))
            ->when($params['userId'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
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
