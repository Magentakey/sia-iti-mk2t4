<?php

namespace App\Http\Controllers;

use App\Models\UserNotification;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lonceng notifikasi milik sendiri. Id akun selalu dari sesi, tidak pernah dari klien (E-02). */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['unread' => ['sometimes', 'boolean'], 'limit' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $userId = $request->user()->id;
        $query = UserNotification::where('user_id', $userId)->orderByDesc('created_at')->orderByDesc('id');
        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        return ApiResponse::success([
            'unread' => UserNotification::where('user_id', $userId)->whereNull('read_at')->count(),
            'items' => $query->limit((int) $request->query('limit', 30))->get()->map(fn (UserNotification $n) => self::item($n))->all(),
        ]);
    }

    public function read(Request $request, string $id): JsonResponse
    {
        $n = UserNotification::where('user_id', $request->user()->id)->findOrFail($id);   // milik orang lain: 404
        if ($n->read_at === null) {
            $n->update(['read_at' => now()]);
        }

        return ApiResponse::success(self::item($n->refresh()));
    }

    public function readAll(Request $request): JsonResponse
    {
        $count = UserNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return ApiResponse::success(['marked' => $count], 'Semua notifikasi ditandai sudah dibaca.');
    }

    public static function item(UserNotification $n): array
    {
        return [
            'id' => $n->id, 'kind' => $n->kind, 'title' => $n->title, 'body' => $n->body, 'url' => $n->url,
            'read' => $n->read_at !== null, 'createdAt' => $n->created_at?->toIso8601String(),
        ];
    }
}
