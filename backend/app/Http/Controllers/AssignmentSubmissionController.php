<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AssignmentSubmission;
use App\Models\AssignmentSubmissionLog;
use App\Models\ClassAssignment;
use App\Models\ClassOffering;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AssignmentScore;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\RichText;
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
            'body' => ['nullable', 'string', $request->input('format') === 'html' ? 'max:30000' : 'max:10000'],
            'format' => ['nullable', 'in:text,html'],
            'file' => ['nullable', 'file', 'max:5120', 'mimes:'.self::MIMES],
        ]);
        $user = $request->user();
        $s = AssignmentSubmission::firstOrNew(['assignment_id' => $task->id, 'student_id' => $user->id]);
        if ($s->graded_at) {
            throw ValidationException::withMessages(['body' => 'Tugas sudah dinilai, tidak bisa diubah.']);
        }
        $format = $in['format'] ?? 'text';
        $body = trim((string) ($in['body'] ?? ''));
        if ($format === 'html') {
            $body = RichText::clean($body);
        }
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
        $s->body_format = $format;
        $s->submitted_at = now();

        DB::transaction(function () use ($request, $s, $task, $user, $old) {
            $action = $s->exists ? 'kirim_ulang' : 'kirim';
            $s->save();
            $lines = [$s->body !== null && $s->body_format === 'html' ? RichText::toText($s->body) : $s->body];
            if ($s->file_name) {
                $lines[] = "Berkas: {$s->file_name} (".max(1, (int) round($s->file_size / 1024)).' KB)'.($request->hasFile('file') ? '' : ', tidak diganti');
            }
            AssignmentSubmissionLog::create([
                'assignment_id' => $task->id, 'student_id' => $user->id, 'action' => $action,
                'late' => $s->submitted_at->gt($task->due_at), 'entry' => implode("\n", array_filter($lines, fn ($l) => $l !== null)),
            ]);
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
                'studentId' => $s->student_id, 'studentName' => $s->student?->name, 'studentUsername' => $s->student?->username,
            ])->all(),
        ]);
    }

    /** Saran nilai tugas berbobot untuk halaman Nilai. Tidak menyimpan apa pun. */
    public function scores(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::findOrFail($id);
        if ($class->lecturer_id !== $request->user()->id) {
            throw new ModelNotFoundException;
        }

        return ApiResponse::success(AssignmentScore::forClass($class));
    }

    /** Riwayat kiriman satu Mahasiswa pada satu tugas, hanya untuk Dosen pengampu. */
    public function log(Request $request, string $id, string $studentId): JsonResponse
    {
        [$task, $class] = $this->resolve($request->user(), $id);
        $rows = AssignmentSubmissionLog::where('assignment_id', $task->id)->where('student_id', $studentId)
            ->orderBy('created_at')->orderBy('id')->get();
        if ($rows->isEmpty()) {
            throw new ModelNotFoundException;
        }
        $student = User::findOrFail($studentId);

        return ApiResponse::success([
            'title' => $task->title, 'classId' => $class->id, 'meetingNumber' => $task->meeting?->number,
            'studentName' => $student->name, 'studentUsername' => $student->username,
            'items' => $rows->map(fn (AssignmentSubmissionLog $l) => [
                'id' => $l->id, 'action' => $l->action, 'late' => $l->late, 'entry' => $l->entry, 'createdAt' => $l->created_at->toIso8601String(),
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
            'id' => $s->id, 'body' => $s->body, 'bodyFormat' => $s->body_format ?? 'text', 'submittedAt' => $s->submitted_at->toIso8601String(),
            'late' => $s->submitted_at->gt($task->due_at),
            'file' => $s->file_path ? ['name' => $s->file_name, 'size' => $s->file_size] : null,
            'score' => $s->score, 'feedback' => $s->feedback, 'gradedAt' => $s->graded_at?->toIso8601String(),
        ];
    }
}
