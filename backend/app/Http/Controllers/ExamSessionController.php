<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\ExamSession;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\ExamNotice;
use App\Support\MeetingChange;
use App\Support\ProgramScope;
use App\Support\ScheduleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Jadwal ujian UTS/UAS per kelas beserta ruang dan pengawas. Staf Akademik dan Staf Prodi (prodinya) menyusun;
 * Dosen membaca kelas yang diampu atau diawasinya; Admin membaca. Bentrok ruang, pengawas, dan peserta ditolak (409).
 */
class ExamSessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(ExamSession::KINDS)], 'programId' => ['sometimes', 'nullable', 'string', 'ulid']]);
        $kind = $input['kind'];
        $user = $request->user();
        $manage = in_array($user->role, [Role::StafAkademik, Role::StafProdi], true);
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'kind' => $kind, 'canManage' => $manage, 'items' => [], 'options' => null]);
        }

        $query = ClassOffering::with(['course', 'lecturer', 'studyProgram'])->where('period_id', $period->id);
        if ($user->role === Role::Dosen) {
            $proctored = ExamSession::where('kind', $kind)->where('proctor_id', $user->id)->select('class_id');
            $query->where(fn ($q) => $q->where('lecturer_id', $user->id)->orWhereIn('id', $proctored));
        } elseif ($user->role === Role::StafProdi) {
            ProgramScope::limitToOwn($user, $query);
        } elseif (! empty($input['programId'])) {
            $query->openToProgram($input['programId']);
        }
        $classes = $query->get();
        $ids = $classes->pluck('id');
        $sessions = ExamSession::with(['room', 'proctor'])->where('kind', $kind)->whereIn('class_id', $ids)->get()->keyBy('class_id');
        $counts = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
            ->whereIn('i.class_id', $ids)->whereIn('k.status', Krs::HOLDING)
            ->groupBy('i.class_id')->selectRaw('i.class_id, count(*) as n')->pluck('n', 'class_id');

        $markers = ClassMeeting::where('exam_type', $kind)->whereNull('cancelled_at')->whereIn('class_id', $ids)->get()->keyBy('class_id');
        $items = $classes->map(function (ClassOffering $c) use ($sessions, $counts, $user, $markers) {
            $s = $sessions->get($c->id);

            return [
                'id' => $c->id, 'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name,
                'programCode' => $c->studyProgram?->code,
                'lecturerName' => $c->lecturer?->name, 'participants' => (int) ($counts[$c->id] ?? 0),
                'isLecturer' => $c->lecturer_id === $user->id, 'isProctor' => $s?->proctor_id === $user->id,
                'session' => $s?->toPayload(), 'markerWarning' => $this->markerWarning($s, $markers->get($c->id)),
            ];
        })->sortBy(fn ($r) => [$r['session'] === null ? 1 : 0, $r['session']['date'] ?? '', $r['session']['startTime'] ?? '', $r['courseCode']])->values();

        return ApiResponse::success([
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"], 'kind' => $kind, 'canManage' => $manage,
            'items' => $items,
            'options' => $manage ? [
                'rooms' => Room::with('studyProgram:id,code')->where('status', 'aktif')->orderBy('code')->get()->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'capacity' => (int) $r->capacity, 'type' => $r->type, 'studyProgramId' => $r->study_program_id, 'studyProgramCode' => $r->studyProgram?->code])->all(),
                'proctors' => User::where('role', Role::Dosen->value)->where('status', 'aktif')->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            ] : null,
        ]);
    }

    /**
     * Jadwal ujian lengkap: semua mata kuliah satu prodi, urut tanggal. Dosen dan Staf Prodi hanya prodinya sendiri;
     * Staf Akademik dan Admin memilih prodi (kosong = semua). Baca saja.
     */
    public function full(Request $request): JsonResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(ExamSession::KINDS)], 'programId' => ['nullable', 'string', 'ulid']]);
        $kind = $input['kind'];
        $user = $request->user();
        $bound = ProgramScope::isProgramBound($user);
        $programId = $bound ? $user->study_program_id : ($input['programId'] ?? null);
        $programs = StudyProgram::orderBy('code')->get(['id', 'code', 'name']);
        $scope = $programId === null ? null : $programs->firstWhere('id', $programId);
        $base = [
            'kind' => $kind, 'period' => null, 'scope' => $scope ? ['id' => $scope->id, 'code' => $scope->code, 'name' => $scope->name] : null,
            'programs' => $bound ? null : $programs->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])->all(),
            'scheduledCount' => 0, 'items' => [],
        ];
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null || ($bound && $programId === null)) {
            return ApiResponse::success($base);
        }

        $classes = ClassOffering::with(['course', 'lecturer'])->where('period_id', $period->id)
            ->when($programId, fn ($q) => $q->where('study_program_id', $programId))->get();
        $sessions = ExamSession::with(['room', 'proctor'])->where('kind', $kind)->whereIn('class_id', $classes->pluck('id'))->get()->keyBy('class_id');
        $items = $classes->map(fn (ClassOffering $c) => [
            'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name,
            'lecturerName' => $c->lecturer?->name, 'session' => $sessions->get($c->id)?->toPayload(),
        ])->sortBy(fn ($r) => [$r['session'] === null ? 1 : 0, $r['session']['date'] ?? '', $r['session']['startTime'] ?? '', $r['courseCode']])->values();

        return ApiResponse::success([
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"],
            'scheduledCount' => $items->whereNotNull('session')->count(), 'items' => $items,
        ] + $base);
    }

    public function save(Request $request, string $id, string $kind): JsonResponse
    {
        abort_unless(in_array($kind, ExamSession::KINDS, true), 404);
        $input = $request->validate([
            'examDate' => ['required', 'date_format:Y-m-d'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i'],
            'roomId' => ['nullable', 'string', 'ulid'],
            'proctorId' => ['nullable', 'string', 'ulid'],
        ]);

        return $this->store($request, $id, $kind, $input);
    }

    /**
     * Samakan jadwal ujian dengan penanda UTS/UAS pada pertemuan, ke salah satu arah (mode). `jadwal` (bawaan): tanggal
     * ujian mengikuti pertemuan bertanda (jam, ruang, pengawas tetap). `pertemuan`: penanda dipindah ke pertemuan kelas
     * yang jatuh pada tanggal ujian; pertemuan tidak dipindah. Dosen pengampu, Staf Prodi (prodinya), Staf Akademik.
     */
    public function align(Request $request, string $id, string $kind): JsonResponse
    {
        abort_unless(in_array($kind, ExamSession::KINDS, true), 404);
        $mode = $request->validate(['mode' => ['nullable', Rule::in(['jadwal', 'pertemuan'])]])['mode'] ?? 'jadwal';
        $class = ClassOffering::findOrFail($id);
        $user = $request->user();
        if ($user->role === Role::Dosen) {
            abort_unless($class->lecturer_id === $user->id, 404);
        } else {
            ProgramScope::hideUnlessManageable($user, $class->study_program_id);
        }
        $session = ExamSession::where('class_id', $class->id)->where('kind', $kind)->firstOrFail();
        $marker = ClassMeeting::where('class_id', $class->id)->where('exam_type', $kind)->whereNull('cancelled_at')->first();
        if ($marker === null) {
            throw ValidationException::withMessages(['kind' => 'Belum ada pertemuan yang ditandai '.strtoupper($kind).'.']);
        }
        $date = $marker->meeting_date->format('Y-m-d');
        if ($date === $session->exam_date->format('Y-m-d')) {
            return ApiResponse::success(null, 'Tanggal ujian sudah sama dengan pertemuan.');
        }

        if ($mode === 'pertemuan') {
            return $this->moveMarker($request, $id, $kind, $session);
        }

        return $this->store($request, $id, $kind, [
            'examDate' => $date, 'startTime' => ClassSchedule::clock($session->start_minute), 'endTime' => ClassSchedule::clock($session->end_minute),
            'roomId' => $session->room_id, 'proctorId' => $session->proctor_id,
        ], aligned: true);
    }

    /** Pindahkan penanda UTS/UAS ke pertemuan kelas pada tanggal ujian; penanda lama dilepas, murid dan dosen diberi tahu. */
    private function moveMarker(Request $request, string $id, string $kind, ExamSession $session): JsonResponse
    {
        return DB::transaction(function () use ($request, $id, $kind, $session) {
            $class = ClassOffering::with(['course', 'period'])->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, pertemuan tidak bisa diubah.', 409, 'period_closed');
            }
            $old = ClassMeeting::where('class_id', $class->id)->where('exam_type', $kind)->whereNull('cancelled_at')->lockForUpdate()->firstOrFail();
            $target = ClassMeeting::where('class_id', $class->id)->whereNull('cancelled_at')->whereDate('meeting_date', $session->exam_date->format('Y-m-d'))
                ->orderBy('start_minute')->lockForUpdate()->first();
            if ($target === null) {
                throw ValidationException::withMessages(['examDate' => 'Tidak ada pertemuan kelas pada tanggal ujian. Pindahkan pertemuan lewat halaman presensi, atau samakan jadwal ujian dengan pertemuan.']);
            }
            if ($target->exam_type !== null && $target->exam_type !== $kind) {
                throw ValidationException::withMessages(['examDate' => 'Pertemuan pada tanggal ujian sudah bertanda '.strtoupper($target->exam_type).'.']);
            }
            $old->forceFill(['exam_type' => null])->save();
            $target->forceFill(['exam_type' => $kind])->save();
            MeetingChange::examMarked($target, $class, $kind, null, (int) $old->number, $request->user());
            Audit::record(
                'attendance.meeting.exam', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $target->id,
                old: ['examType' => null, 'fromNumber' => $old->number], new: ['examType' => $kind, 'number' => $target->number, 'aligned' => true],
            );

            return ApiResponse::success(['meetingNumber' => (int) $target->number, 'meetingDate' => $target->meeting_date->format('Y-m-d'), 'fromNumber' => (int) $old->number], "Penanda {$this->label($kind)} dipindah ke pertemuan {$target->number}.");
        });
    }

    private function label(string $kind): string
    {
        return strtoupper($kind);
    }

    private function store(Request $request, string $id, string $kind, array $input, bool $aligned = false): JsonResponse
    {
        $start = $this->minutes($input['startTime']);
        $end = $this->minutes($input['endTime']);
        if ($end <= $start) {
            throw ValidationException::withMessages(['endTime' => 'Jam selesai harus setelah jam mulai.']);
        }
        if ($input['examDate'] < ClassMeeting::now()->format('Y-m-d')) {
            throw ValidationException::withMessages(['examDate' => 'Tanggal ujian tidak boleh di masa lalu.']);
        }

        return DB::transaction(function () use ($request, $id, $kind, $input, $start, $end, $aligned) {
            $class = ClassOffering::with(['course', 'period'])->whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), $class->study_program_id);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, jadwal ujian tidak bisa diubah.', 409, 'period_closed');
            }
            $room = null;
            if (! empty($input['roomId'])) {
                $room = Room::whereKey($input['roomId'])->where('status', 'aktif')->first()
                    ?? throw ValidationException::withMessages(['roomId' => 'Ruang tidak ditemukan atau tidak aktif.']);
                if ($owner = ScheduleRules::roomOwnerMismatch($room, $class, $input['examDate'])) {
                    throw ValidationException::withMessages(['roomId' => $owner]);
                }
            }
            $proctor = null;
            if (! empty($input['proctorId'])) {
                $proctor = User::whereKey($input['proctorId'])->where('role', Role::Dosen->value)->where('status', 'aktif')->first()
                    ?? throw ValidationException::withMessages(['proctorId' => 'Pengawas harus Dosen aktif.']);
            }
            $students = ExamNotice::students($class->id);
            if ($room !== null && $students->count() > $room->capacity) {
                throw ValidationException::withMessages(['roomId' => "Kapasitas ruang {$room->capacity}, peserta kelas {$students->count()}."]);
            }

            $existing = ExamSession::where('class_id', $class->id)->where('kind', $kind)->lockForUpdate()->first();
            $others = ExamSession::whereDate('exam_date', $input['examDate'])->where('start_minute', '<', $end)->where('end_minute', '>', $start)
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->get();
            if ($room !== null && $others->contains('room_id', $room->id)) {
                return ApiResponse::error("Ruang {$room->code} sudah dipakai ujian lain pada jam yang beririsan.", 409, 'room_conflict');
            }
            if ($proctor !== null && $others->contains('proctor_id', $proctor->id)) {
                return ApiResponse::error("{$proctor->name} sudah mengawasi ujian lain pada jam yang beririsan.", 409, 'proctor_conflict');
            }
            $otherClasses = $others->where('class_id', '!=', $class->id)->pluck('class_id');
            if ($students->isNotEmpty() && $otherClasses->isNotEmpty()) {
                $clash = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')
                    ->whereIn('k.student_id', $students)->whereIn('i.class_id', $otherClasses)->whereIn('k.status', Krs::HOLDING)
                    ->distinct()->count('k.student_id');
                if ($clash > 0) {
                    return ApiResponse::error("{$clash} mahasiswa peserta kelas ini punya ujian lain pada jam yang beririsan.", 409, 'student_conflict');
                }
            }

            $old = $existing?->snapshot();
            $oldProctor = $existing?->proctor_id;
            $session = $existing ?? new ExamSession(['class_id' => $class->id, 'kind' => $kind]);
            $session->fill(['exam_date' => $input['examDate'], 'start_minute' => $start, 'end_minute' => $end, 'room_id' => $room?->id, 'proctor_id' => $proctor?->id]);
            $marker = fn () => $this->markerWarning($session, ClassMeeting::where('class_id', $class->id)->where('exam_type', $kind)->whereNull('cancelled_at')->first());
            if ($existing !== null && $session->snapshot() === $old) {
                return ApiResponse::success($session->load(['room', 'proctor'])->toPayload() + ['markerWarning' => $marker()], 'Tidak ada perubahan.');
            }
            $session->save();
            ExamNotice::saved($class, $session, $oldProctor, $existing === null);
            Audit::record(
                'exam.session.set', actor: $request->user(), request: $request, objectType: 'exam_session', objectId: $session->id,
                old: $old, new: $session->snapshot() + ['classId' => $class->id, 'kind' => $kind] + ($aligned ? ['aligned' => true] : []),
            );

            return ApiResponse::success($session->load(['room', 'proctor'])->toPayload() + ['markerWarning' => $marker()], 'Jadwal ujian disimpan.', $existing === null ? 201 : 200);
        });
    }

    public function destroy(Request $request, string $id, string $kind): JsonResponse
    {
        abort_unless(in_array($kind, ExamSession::KINDS, true), 404);

        return DB::transaction(function () use ($request, $id, $kind) {
            $class = ClassOffering::with(['course', 'period'])->whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), $class->study_program_id);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, jadwal ujian tidak bisa diubah.', 409, 'period_closed');
            }
            $session = ExamSession::where('class_id', $class->id)->where('kind', $kind)->lockForUpdate()->firstOrFail();
            $old = $session->snapshot();
            $session->delete();
            ExamNotice::removed($class, $kind, $old['proctorId']);
            Audit::record('exam.session.delete', actor: $request->user(), request: $request, objectType: 'exam_session', objectId: $session->id, old: $old + ['classId' => $class->id, 'kind' => $kind]);

            return ApiResponse::success(null, 'Jadwal ujian dihapus.');
        });
    }

    /** Peringatan bila penanda UTS/UAS di pertemuan jatuh pada tanggal lain dari jadwal ujian; hanya informasi, tidak menolak. */
    private function markerWarning(?ExamSession $session, ?ClassMeeting $marker): ?array
    {
        if ($session === null || $marker === null || $marker->meeting_date->format('Y-m-d') === $session->exam_date->format('Y-m-d')) {
            return null;
        }

        return ['meetingNumber' => (int) $marker->number, 'meetingDate' => $marker->meeting_date->format('Y-m-d'), 'examDate' => $session->exam_date->format('Y-m-d')];
    }

    private function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }
}
