<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassForumComment;
use App\Models\ClassForumPost;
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
 * Forum kelas (v1.56.0). Topik hanya ditulis Dosen pengampu; Dosen dan Mahasiswa peserta (KRS disetujui) membaca
 * dan berkomentar. Kelas lain dijawab 404. Teks disimpan apa adanya (di-escape klien). Periode selesai menutup
 * topik dan komentar baru. Komentar tidak diubah atau dihapus; topik hanya dihapus Dosen pengampu.
 */
class ClassForumController extends Controller
{
    private const MAX_POSTS_PER_CLASS = 200;

    /** Kelas periode aktif yang boleh dibuka forumnya oleh akun ini. */
    public function classes(Request $request): JsonResponse
    {
        $user = $request->user();
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'items' => []]);
        }

        $query = ClassOffering::with('course')->where('period_id', $period->id);
        if ($user->role === Role::Dosen) {
            $query->where('lecturer_id', $user->id);
        } else {
            $query->whereIn('id', DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')
                ->where('krs.student_id', $user->id)->where('krs.status', 'disetujui')->where('krs.period_id', $period->id)
                ->select('krs_items.class_id'));
        }
        $classes = $query->get();
        $counts = ClassForumPost::whereIn('class_id', $classes->pluck('id'))->selectRaw('class_id, count(*) as total')->groupBy('class_id')->pluck('total', 'class_id');

        return ApiResponse::success([
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"],
            'items' => $classes->map(fn (ClassOffering $c) => [
                'id' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name,
                'className' => $c->name, 'postCount' => (int) ($counts[$c->id] ?? 0),
            ])->sortBy('courseCode')->values()->all(),
        ]);
    }

    public function index(Request $request, string $id): JsonResponse
    {
        $class = $this->access($request->user(), $id);

        return ApiResponse::success(
            ClassForumPost::where('class_id', $class->id)->with('author')->withCount('comments')
                ->orderByDesc('created_at')->orderByDesc('id')->limit(self::MAX_POSTS_PER_CLASS)->get()
                ->map(fn (ClassForumPost $p) => $this->present($p))->all(),
        );
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $class = $this->access($user, $id);
        $this->ensureOpen($class, 'title');
        $data = $request->validate(['title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:2000']]);
        $title = trim($data['title']);
        $body = trim($data['body']);
        if ($title === '' || $body === '') {
            throw ValidationException::withMessages([($title === '' ? 'title' : 'body') => 'Tidak boleh kosong.']);
        }
        if (ClassForumPost::where('class_id', $class->id)->count() >= self::MAX_POSTS_PER_CLASS) {
            throw ValidationException::withMessages(['title' => 'Jumlah topik forum kelas ini sudah mencapai batas.']);
        }

        $post = DB::transaction(function () use ($request, $class, $user, $title, $body) {
            $p = ClassForumPost::create(['class_id' => $class->id, 'user_id' => $user->id, 'title' => $title, 'body' => $body]);
            Audit::record('class_forum.post', actor: $user, request: $request, objectType: 'class_forum_post', objectId: $p->id, new: ['classId' => $class->id, 'title' => $title]);

            return $p;
        });

        Notifier::safely(fn () => Notifier::send(
            AttendanceStats::participantIds($class)->all(), 'pengumuman', "Forum {$class->course?->code}: topik baru",
            "{$user->name} membuat topik {$title}.", "/forum-kelas?classId={$class->id}",
        ));

        return ApiResponse::success($this->present($post->load('author')->loadCount('comments')), 'Topik dibuat.', 201);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $post = ClassForumPost::findOrFail($id);
        $this->access($user, $post->class_id);

        DB::transaction(function () use ($request, $post, $user) {
            Audit::record('class_forum.delete', actor: $user, request: $request, objectType: 'class_forum_post', objectId: $post->id, old: ['classId' => $post->class_id, 'title' => $post->title]);
            $post->delete();
        });

        return ApiResponse::success(null, 'Topik dihapus.');
    }

    public function comments(Request $request, string $id): JsonResponse
    {
        $post = ClassForumPost::findOrFail($id);
        $this->access($request->user(), $post->class_id);

        return ApiResponse::success(
            $post->comments()->with('author')->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (ClassForumComment $c) => $this->presentComment($c))->all(),
        );
    }

    public function comment(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $post = ClassForumPost::findOrFail($id);
        $class = $this->access($user, $post->class_id);
        $this->ensureOpen($class, 'body');
        $body = trim($request->validate(['body' => ['required', 'string', 'max:1000']])['body']);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Komentar tidak boleh kosong.']);
        }

        $comment = DB::transaction(function () use ($request, $post, $user, $body) {
            $c = $post->comments()->create(['user_id' => $user->id, 'body' => $body]);
            Audit::record('class_forum.comment', actor: $user, request: $request, objectType: 'class_forum_post', objectId: $post->id, new: ['commentId' => $c->id]);

            return $c;
        });

        // Dosen menulis: peserta diberi tahu. Mahasiswa menulis: hanya Dosen pengampu.
        Notifier::safely(fn () => Notifier::send(
            $user->role === Role::Dosen ? AttendanceStats::participantIds($class)->all() : $class->lecturer_id, 'komentar',
            "Komentar forum {$class->course?->code}", "{$user->name} berkomentar di topik {$post->title}.", "/forum-kelas?classId={$class->id}",
        ));

        return ApiResponse::success($this->presentComment($comment->refresh()->load('author')), 'Komentar dikirim.', 201);
    }

    /** Dosen pengampu atau Mahasiswa peserta; selain itu 404. */
    private function access(User $user, string $classId): ClassOffering
    {
        $class = ClassOffering::with('course', 'period')->findOrFail($classId);
        $allowed = $user->role === Role::Dosen
            ? $class->lecturer_id === $user->id
            : AttendanceStats::participantIds($class)->contains($user->id);
        if (! $allowed) {
            throw new ModelNotFoundException;
        }

        return $class;
    }

    private function ensureOpen(ClassOffering $class, string $field): void
    {
        if ($class->period?->status === 'selesai') {
            throw ValidationException::withMessages([$field => 'Periode kelas ini sudah selesai, forum ditutup.']);
        }
    }

    private function present(ClassForumPost $p): array
    {
        return [
            'id' => $p->id, 'classId' => $p->class_id, 'title' => $p->title, 'body' => $p->body,
            'createdAt' => $p->created_at?->toIso8601String(), 'authorId' => $p->user_id, 'authorName' => $p->author?->name,
            'commentCount' => (int) ($p->comments_count ?? 0),
        ];
    }

    private function presentComment(ClassForumComment $c): array
    {
        return [
            'id' => $c->id, 'body' => $c->body, 'createdAt' => $c->created_at?->toIso8601String(),
            'authorId' => $c->user_id, 'authorName' => $c->author?->name, 'authorRole' => $c->author?->role?->value,
        ];
    }
}
