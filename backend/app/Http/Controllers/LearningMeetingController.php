<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassOffering;
use App\Models\Krs;
use App\Models\MeetingComment;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\LearningSchedule;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Detail satu pertemuan pembelajaran dan kolom komentarnya. Hanya Dosen pengampu dan Mahasiswa yang memegang KRS
 * (diajukan/disetujui) di kelas itu; selain itu 404 supaya keberadaan kelas tidak terbaca (E-02, I-01).
 */
class LearningMeetingController extends Controller
{
    public function show(Request $request, string $classId, int $number): JsonResponse
    {
        [$class, $entry] = $this->resolve($request->user(), $classId, $number);

        return ApiResponse::success($this->payload($class, $entry));
    }

    public function comment(Request $request, string $classId, int $number): JsonResponse
    {
        [$class, $entry] = $this->resolve($request->user(), $classId, $number);
        $input = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $body = trim($input['body']);
        if ($body === '') {
            return ApiResponse::error('Komentar tidak boleh kosong.', 422, 'validation_error', ['body' => ['Komentar tidak boleh kosong.']]);
        }

        $user = $request->user();
        $comment = DB::transaction(function () use ($class, $number, $user, $body, $request) {
            $c = MeetingComment::create(['class_id' => $class->id, 'number' => $number, 'user_id' => $user->id, 'body' => $body]);
            Audit::record('meeting.comment.post', actor: $user, request: $request, objectType: 'class', objectId: $class->id, new: ['number' => $number, 'commentId' => $c->id]);

            return $c;
        });

        Notifier::safely(function () use ($class, $number, $user, $entry) {
            $url = "/jadwal?kelas={$class->id}&pertemuan={$number}";
            $title = "Komentar baru: {$entry['courseCode']} pertemuan {$number}";
            if ($user->role === Role::Dosen) {
                Notifier::send($this->studentIds($class)->all(), 'komentar', $title, "{$user->name} (dosen) menulis komentar di pertemuan {$number} {$entry['courseName']}.", $url);
            } else {
                Notifier::send($class->lecturer_id, 'komentar', $title, "{$user->name} menanggapi pertemuan {$number} {$entry['courseName']}.", $url);
            }
        });

        return ApiResponse::success($this->commentItem($comment->load('author')), 'Komentar dikirim.', 201);
    }

    /** @return array{0: ClassOffering, 1: array<string,mixed>} */
    private function resolve(User $user, string $classId, int $number): array
    {
        $class = ClassOffering::with(['course', 'lecturer', 'schedules.room', 'period'])->find($classId);
        $allowed = $class !== null && match ($user->role) {
            Role::Dosen => $class->lecturer_id === $user->id,
            Role::Mahasiswa => $this->studentIds($class)->contains($user->id),
            default => false,
        };
        abort_unless($allowed, 404);

        // Mahasiswa: hitung bersama kelas lain di KRS-nya supaya bentrok terlihat.
        $classes = collect([$class]);
        if ($user->role === Role::Mahasiswa) {
            $ids = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
                ->where('k.student_id', $user->id)->where('k.period_id', $class->period_id)->whereIn('k.status', Krs::HOLDING)->pluck('i.class_id');
            $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])->whereIn('id', $ids)->get();
        }
        $entry = collect(LearningSchedule::markConflicts(LearningSchedule::entries($classes, $class->period)))
            ->first(fn ($e) => $e['classId'] === $class->id && $e['number'] === $number);
        abort_if($entry === null, 404);

        return [$class, $entry];
    }

    private function studentIds(ClassOffering $class)
    {
        return DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
            ->where('i.class_id', $class->id)->whereIn('k.status', Krs::HOLDING)->pluck('k.student_id');
    }

    private function payload(ClassOffering $class, array $entry): array
    {
        $comments = MeetingComment::with('author')->where('class_id', $class->id)->where('number', $entry['number'])
            ->orderBy('created_at')->orderBy('id')->get();

        return [
            'meeting' => $entry + ['participants' => $this->studentIds($class)->count(), 'commentCount' => $comments->count()],
            'comments' => $comments->map(fn (MeetingComment $c) => $this->commentItem($c))->all(),
        ];
    }

    private function commentItem(MeetingComment $c): array
    {
        return [
            'id' => $c->id, 'body' => $c->body, 'createdAt' => $c->created_at?->toIso8601String(),
            'authorId' => $c->user_id, 'authorName' => $c->author?->name, 'authorRole' => $c->author?->role?->value,
        ];
    }
}
