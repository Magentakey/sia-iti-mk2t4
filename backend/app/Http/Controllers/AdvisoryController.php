<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AdvisoryMessage;
use App\Models\Krs;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\SkkmProgress;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Konsultasi mahasiswa dan Dosen PA. Mahasiswa hanya membaca dan menulis thread miliknya; Dosen hanya thread
 * mahasiswa bimbingan aktifnya, relasi dicek di server (E-02, I-01). Pesan tidak bisa diubah atau dihapus (R-02);
 * isi disimpan apa adanya dan di-escape oleh klien.
 */
class AdvisoryController extends Controller
{
    private const LIMIT = 200;

    public function mine(Request $request): JsonResponse
    {
        $student = $request->user();
        $advisorId = AcademicRelations::advisorIdOf($student->id);
        $this->markRead($student->id, $student->id);

        return ApiResponse::success([
            'advisor' => $advisorId ? ['id' => $advisorId, 'name' => User::whereKey($advisorId)->value('name')] : null,
            'krsStatus' => $this->krsStatus($student->id),
            'messages' => $this->thread($student->id, $student->id),
        ]);
    }

    public function sendMine(Request $request): JsonResponse
    {
        $student = $request->user();
        $input = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1500']]);
        $advisorId = AcademicRelations::advisorIdOf($student->id);
        if ($advisorId === null) {
            return ApiResponse::error('Anda belum memiliki Dosen PA. Hubungi Staf Prodi.', 409, 'no_advisor');
        }
        $m = $this->post($student->id, $student->id, $input['body'], $request);
        Notifier::safely(fn () => Notifier::send($advisorId, 'konsultasi', "Pesan dari {$student->name}", $input['body'], '/konsultasi'));

        return ApiResponse::success(self::item($m, $student->id), 'Pesan terkirim.', 201);
    }

    /** Mahasiswa bimbingan aktif beserta pesan yang belum dibaca dan pesan terakhir. */
    public function students(Request $request): JsonResponse
    {
        $me = $request->user();
        $ids = AdvisorAssignment::where('lecturer_id', $me->id)->whereNull('ended_at')->pluck('student_id');
        $students = User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'identity_number', 'entry_year', 'study_program_id']);
        $skkm = SkkmProgress::for($students);
        $rows = $students->map(function (User $s) use ($skkm) {
            $last = AdvisoryMessage::where('student_id', $s->id)->orderByDesc('created_at')->orderByDesc('id')->first();

            return [
                'studentId' => $s->id, 'studentName' => $s->name, 'studentIdentity' => $s->identity_number, 'skkm' => $skkm[$s->id],
                'unread' => AdvisoryMessage::where('student_id', $s->id)->where('author_id', $s->id)->whereNull('read_at')->count(),
                'lastMessage' => $last ? mb_substr($last->body, 0, 80) : null, 'lastAt' => $last?->created_at?->toIso8601String(),
            ];
        })->sortByDesc(fn ($r) => $r['lastAt'] ?? '')->values()->all();

        return ApiResponse::success($rows);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $student = $this->advisee($request->user(), $id);
        $this->markRead($student->id, $request->user()->id);

        return ApiResponse::success([
            'student' => ['id' => $student->id, 'name' => $student->name, 'identity' => $student->identity_number],
            'krsStatus' => $this->krsStatus($student->id),
            'skkm' => SkkmProgress::for(collect([$student]))[$student->id],
            'messages' => $this->thread($student->id, $request->user()->id),
        ]);
    }

    public function sendAdvisor(Request $request, string $id): JsonResponse
    {
        $me = $request->user();
        $student = $this->advisee($me, $id);
        $input = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1500']]);
        $m = $this->post($student->id, $me->id, $input['body'], $request);
        Notifier::safely(fn () => Notifier::send($student->id, 'konsultasi', "Pesan dari Dosen PA {$me->name}", $input['body'], '/konsultasi'));

        return ApiResponse::success(self::item($m, $me->id), 'Pesan terkirim.', 201);
    }

    /** Dosen PA aktif mahasiswa itu; selain itu 404 (sama seperti tidak ada). */
    private function advisee(User $lecturer, string $studentId): User
    {
        $student = User::where('role', Role::Mahasiswa->value)->find($studentId);
        if ($student === null || ! AcademicRelations::isAdvisorOf($lecturer, $student->id)) {
            throw new ModelNotFoundException;
        }

        return $student;
    }

    private function post(string $studentId, string $authorId, string $body, Request $request): AdvisoryMessage
    {
        $m = AdvisoryMessage::create(['student_id' => $studentId, 'author_id' => $authorId, 'body' => $body]);
        Audit::record('advisory.message', actor: $request->user(), request: $request, objectType: 'advisory_thread', objectId: $studentId, new: ['messageId' => $m->id]);

        return $m;
    }

    /** Tandai pesan pihak lain sebagai dibaca oleh pembaca ini. */
    private function markRead(string $studentId, string $readerId): void
    {
        AdvisoryMessage::where('student_id', $studentId)->where('author_id', '!=', $readerId)->whereNull('read_at')->update(['read_at' => now()]);
    }

    private function thread(string $studentId, string $viewerId): array
    {
        $names = [];
        $rows = AdvisoryMessage::where('student_id', $studentId)->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT)->get()->reverse()->values();
        foreach ($rows->pluck('author_id')->unique() as $aid) {
            $names[$aid] = User::whereKey($aid)->value('name');
        }

        return $rows->map(fn (AdvisoryMessage $m) => self::item($m, $viewerId, $names[$m->author_id] ?? null))->all();
    }

    private function krsStatus(string $studentId): ?string
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();

        return $period ? Krs::where('student_id', $studentId)->where('period_id', $period->id)->value('status') : null;
    }

    public static function item(AdvisoryMessage $m, string $viewerId, ?string $authorName = null): array
    {
        return [
            'id' => $m->id, 'mine' => $m->author_id === $viewerId, 'authorName' => $authorName ?? User::whereKey($m->author_id)->value('name'),
            'body' => $m->body, 'createdAt' => $m->created_at?->toIso8601String(), 'read' => $m->read_at !== null,
        ];
    }
}
