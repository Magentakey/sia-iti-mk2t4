<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pengumuman kampus. Semua role membaca pengumuman yang ditujukan kepadanya ("semua" atau rolenya sendiri);
 * penyaringan dilakukan di server. Hanya penulis atau Admin yang boleh mengubah atau menghapus (E-02).
 */
class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules());
        $user = $request->user();
        $query = Announcement::with('author:id,name')->whereIn('audience', ['semua', $user->role->value]);
        Listing::search($query, ['title', 'body'], $request->query('q'));
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (Announcement $a) => self::item($a, $user));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $a = DB::transaction(function () use ($request, $input) {
            $a = Announcement::create($input + ['author_id' => $request->user()->id]);
            Audit::record('announcement.create', actor: $request->user(), request: $request, objectType: 'announcement', objectId: $a->id, new: ['title' => $a->title, 'audience' => $a->audience]);

            return $a;
        });

        Notifier::safely(function () use ($a) {
            $roles = $a->audience === 'semua' ? null : [$a->audience];
            Notifier::send(Notifier::everyone($roles), 'pengumuman', $a->title, $a->body, '/pengumuman');
        });

        return ApiResponse::success(self::item($a->load('author:id,name'), $request->user()), 'Pengumuman diterbitkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $input = $this->validated($request);
        $a = Announcement::findOrFail($id);
        $this->assertOwner($request->user(), $a);
        $old = ['title' => $a->title, 'audience' => $a->audience];
        $a->update($input);
        Audit::record('announcement.update', actor: $request->user(), request: $request, objectType: 'announcement', objectId: $a->id, old: $old, new: ['title' => $a->title, 'audience' => $a->audience]);

        return ApiResponse::success(self::item($a->load('author:id,name'), $request->user()), 'Pengumuman diperbarui.');
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $a = Announcement::findOrFail($id);
        $this->assertOwner($request->user(), $a);
        $a->delete();
        Audit::record('announcement.delete', actor: $request->user(), request: $request, objectType: 'announcement', objectId: $id, old: ['title' => $a->title]);

        return ApiResponse::success(null, 'Pengumuman dihapus.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:3', 'max:5000'],
            'audience' => ['sometimes', Rule::in(['semua', ...array_map(fn (Role $r) => $r->value, Role::cases())])],
        ]) + ['audience' => 'semua'];
    }

    /** Penulis atau Admin saja; selain itu 404 (sama seperti tidak ada). */
    private function assertOwner(User $user, Announcement $a): void
    {
        if ($user->role !== Role::Admin && $a->author_id !== $user->id) {
            throw new ModelNotFoundException;
        }
    }

    public static function item(Announcement $a, User $viewer): array
    {
        return [
            'id' => $a->id, 'title' => $a->title, 'body' => $a->body, 'audience' => $a->audience,
            'authorName' => $a->author?->name, 'createdAt' => $a->created_at?->toIso8601String(),
            'canEdit' => $viewer->role === Role::Admin || $a->author_id === $viewer->id,
        ];
    }
}
