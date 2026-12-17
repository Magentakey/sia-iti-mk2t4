<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AssignmentSubmission;
use App\Models\ClassAssignment;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pengumpulan tugas. Mahasiswa peserta mengirim teks dan/atau satu berkas dan boleh mengganti sampai tenggat
 * (setelahnya hanya bila tugas mengizinkan terlambat), selama belum dinilai. Dosen pengampu menilai 0-100.
 */
class AssignmentSubmissionController extends Controller
{
    private const MIMES = 'pdf,doc,docx,ppt,pptx,xls,xlsx,zip,txt,png,jpg,jpeg';

    public function mine(Request $request, string $id): JsonResponse
    {
        [$task] = $this->resolve($request->user(), $id);
        $s = AssignmentSubmission::where('assignment_id', $task->id)->where('student_id', $request->user()->id)->first();

        return ApiResponse::success($s ? $this->present($s, $task) : null);
    }

    public function submit(Request $request, string $id): JsonResponse
    {
        [$task, $class] = $this->resolve($request->user(), $id);
        $this->assertOpen($class);
        if (now()->gt($task->due_at) && ! $task->allow_late) {
            throw ValidationException::withMessages(['body' => 'Tenggat sudah lewat dan tugas ini tidak menerima keterlambatan.']);
        }
        $in = $request->validate([
            'body' => ['nullable', 'string', 'max:10000'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:'.self::MIMES],
        ]);
        $user = $request->user();
        $s = AssignmentSubmission::firstOrNew(['assignment_id' => $task->id, 'student_id' => $user->id]);
        if ($s->graded_at) {
            throw ValidationException::withMessages(['body' => 'Tugas sudah dinilai, tidak bisa diubah.']);
        }
        $body = trim((string) ($in['body'] ?? ''));
        $file = $request->file('file');
        if ($body === '' && ! $file && ! $s->file_path) {
            throw ValidationException::withMessages(['body' => 'Isi jawaban atau lampirkan berkas.']);
        }

        $old = null;
        if ($file) {
            $old = $s->file_path;
            $ext = strtolower((string) $file->guessExtension());
            $s->file_path = $file->storeAs("submissions/{$task->id}", Str::ulid().'.'.$ext, 'local');
            $shown = trim((string) preg_replace('/[^\p{L}\p{N}\-_. ()]/u', '_', basename($file->getClientOriginalName())));
            $s->file_name = Str::limit($shown, 150, '') ?: "berkas.{$ext}";
            $s->file_size = (int) $file->getSize();
        }
        $s->body = $body !== '' ? $body : null;
        $s->submitted_at = now();

        DB::transaction(function () use ($request, $s, $task, $user, $old) {
            $s->save();
            Audit::record('assignment.submit', actor: $user, request: $request, objectType: 'assignment_submission', objectId: $s->id, new: ['assignmentId' => $task->id, 'fileName' => $s->file_name]);
            if ($old) {
                DB::afterCommit(fn () => Storage::disk('local')->delete($old));
            }
        });

        return ApiResponse::success($this->present($s, $task), 'Tugas terkumpul.');
    }

    public function index(Request $request, string $id): JsonResponse
    {
        [$task, $class] = $this->resolve($request->user(), $id);
        $rows = AssignmentSubmission::with('student')->where('assignment_id', $task->id)->orderBy('submitted_at')->get();

        return ApiResponse::success([
            'participantCount' => AttendanceStats::participantIds($class)->count(),
            'items' => $rows->map(fn (AssignmentSubmission $s) => $this->present($s, $task) + [
                'studentName' => $s->student?->name, 'studentUsername' => $s->student?->username,
            ])->all(),
        ]);
    }

    public function grade(Request $request, string $id): JsonResponse
    {
        $s = AssignmentSubmission::findOrFail($id);
        [$task, $class] = $this->resolve($request->user(), $s->assignment_id);
        $this->assertOpen($class);
        $in = $request->validate([
            'score' => ['required', 'integer', 'between:0,100'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);
        $old = ['score' => $s->score];

        DB::transaction(function () use ($request, $s, $in, $old) {
            $s->update(['score' => $in['score'], 'feedback' => $in['feedback'] ?? null, 'graded_at' => now()]);
            Audit::record('assignment.grade', actor: $request->user(), request: $request, objectType: 'assignment_submission', objectId: $s->id, old: $old, new: ['score' => $s->score]);
        });
        Notifier::safely(fn () => Notifier::send([$s->student_id], 'pembelajaran', "Tugas dinilai: {$class->course?->code}", "{$task->title} sudah dinilai.", '/materi-kelas'));

        return ApiResponse::success($this->present($s, $task), 'Nilai tersimpan.');
    }

    /** Unduh berkas jawaban: pemiliknya atau Dosen pengampu. */
    public function download(Request $request, string $id)
    {
        $s = AssignmentSubmission::findOrFail($id);
        $this->resolve($request->user(), $s->assignment_id);
        $owner = $request->user()->role === Role::Dosen || $s->student_id === $request->user()->id;
        if (! $owner || ! $s->file_path || ! Storage::disk('local')->exists($s->file_path)) {
            throw new ModelNotFoundException;
        }

        return Storage::disk('local')->download($s->file_path, $s->file_name, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{0: ClassAssignment, 1: ClassOffering} */
    private function resolve(User $user, string $id): array
    {
        $task = ClassAssignment::findOrFail($id);
        $class = ClassOffering::with('course', 'period')->findOrFail($task->class_id);
        $allowed = $user->role === Role::Dosen
            ? $class->lecturer_id === $user->id
            : AttendanceStats::participantIds($class)->contains($user->id);
        if (! $allowed) {
            throw new ModelNotFoundException;
        }

        return [$task, $class];
    }

    private function assertOpen(ClassOffering $class): void
    {
        if ($class->period?->status === 'selesai') {
            throw ValidationException::withMessages(['body' => 'Periode kelas ini sudah selesai.']);
        }
    }

    private function present(AssignmentSubmission $s, ClassAssignment $task): array
    {
        return [
            'id' => $s->id, 'body' => $s->body, 'submittedAt' => $s->submitted_at->toIso8601String(),
            'late' => $s->submitted_at->gt($task->due_at),
            'file' => $s->file_path ? ['name' => $s->file_name, 'size' => $s->file_size] : null,
            'score' => $s->score, 'feedback' => $s->feedback, 'gradedAt' => $s->graded_at?->toIso8601String(),
        ];
    }
}
