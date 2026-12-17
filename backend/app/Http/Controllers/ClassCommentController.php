<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassAssignment;
use App\Models\ClassComment;
use App\Models\ClassMaterial;
use App\Models\ClassOffering;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Komentar pada satu materi atau tugas. Hanya Dosen pengampu dan Mahasiswa peserta (KRS disetujui); selain itu 404.
 * Teks disimpan apa adanya (di-escape klien), tanpa ubah atau hapus.
 */
class ClassCommentController extends Controller
{
    public function index(Request $request, string $id): JsonResponse
    {
        [$item] = $this->resolve($request->user(), $id);

        return ApiResponse::success(
            $item->comments()->with('author')->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (ClassComment $c) => $this->present($c))->all(),
        );
    }

    public function store(Request $request, string $id): JsonResponse
    {
        [$item, $class] = $this->resolve($request->user(), $id);
        if ($class->period?->status === 'selesai') {
            throw ValidationException::withMessages(['body' => 'Periode kelas ini sudah selesai, komentar ditutup.']);
        }
        $body = trim($request->validate(['body' => ['required', 'string', 'max:1000']])['body']);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Komentar tidak boleh kosong.']);
        }

        $user = $request->user();
        $comment = DB::transaction(function () use ($request, $item, $user, $body) {
            $c = $item->comments()->create(['user_id' => $user->id, 'body' => $body]);
            Audit::record('class_material.comment', actor: $user, request: $request, objectType: 'class_material', objectId: $item->id, new: ['commentId' => $c->id]);

            return $c;
        });

        $this->notify($item, $class, $user);

        return ApiResponse::success($this->present($comment->refresh()->load('author')), 'Komentar dikirim.', 201);
    }

    /** @return array{0: ClassMaterial, 1: ClassOffering} */
    private function resolve(User $user, string $id): array
    {
        $item = ClassMaterial::find($id) ?? ClassAssignment::findOrFail($id);
        $class = ClassOffering::with('course', 'period')->findOrFail($item->class_id);
        $allowed = $user->role === Role::Dosen
            ? $class->lecturer_id === $user->id
            : AttendanceStats::participantIds($class)->contains($user->id);
        if (! $allowed) {
            throw new ModelNotFoundException;
        }

        return [$item, $class];
    }

    private function notify(ClassMaterial $item, ClassOffering $class, User $user): void
    {
        Notifier::safely(function () use ($item, $class, $user) {
            $lecturer = $user->role === Role::Dosen;
            $number = $item->meeting?->number;
            // Dosen menulis: peserta diberi tahu. Mahasiswa menulis: hanya dosen pengampu.
            $to = $lecturer ? AttendanceStats::participantIds($class)->all() : $class->lecturer_id;
            $root = $lecturer ? '/materi-kelas' : '/kelas-saya';
            $url = $number ? "{$root}/{$class->id}/pertemuan/{$number}/{$item->kind}" : ($lecturer ? $root : "{$root}/{$class->id}/materi");
            Notifier::send($to, 'komentar', "Komentar baru: {$class->course?->code}", "{$user->name} menulis komentar di {$item->kind} {$item->title}.", $url);
        });
    }

    private function present(ClassComment $c): array
    {
        return [
            'id' => $c->id, 'body' => $c->body, 'createdAt' => $c->created_at?->toIso8601String(),
            'authorId' => $c->user_id, 'authorName' => $c->author?->name, 'authorRole' => $c->author?->role?->value,
        ];
    }
}
