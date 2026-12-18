<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ExamSession;
use App\Models\Krs;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\ExamNotice;
use App\Support\ProgramScope;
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
        $input = $request->validate(['kind' => ['required', Rule::in(ExamSession::KINDS)]]);
        $kind = $input['kind'];
        $user = $request->user();
        $manage = in_array($user->role, [Role::StafAkademik, Role::StafProdi], true);
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'kind' => $kind, 'canManage' => $manage, 'items' => [], 'options' => null]);
        }

        $query = ClassOffering::with(['course', 'lecturer'])->where('period_id', $period->id);
        if ($user->role === Role::Dosen) {
            $proctored = ExamSession::where('kind', $kind)->where('proctor_id', $user->id)->select('class_id');
            $query->where(fn ($q) => $q->where('lecturer_id', $user->id)->orWhereIn('id', $proctored));
        } elseif ($user->role === Role::StafProdi) {
            ProgramScope::limitToOwn($user, $query);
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
                'lecturerName' => $c->lecturer?->name, 'participants' => (int) ($counts[$c->id] ?? 0),
                'isLecturer' => $c->lecturer_id === $user->id, 'isProctor' => $s?->proctor_id === $user->id,
                'session' => $s?->toPayload(), 'markerWarning' => $this->markerWarning($s, $markers->get($c->id)),
            ];
        })->sortBy(fn ($r) => [$r['session'] === null ? 1 : 0, $r['session']['date'] ?? '', $r['session']['startTime'] ?? '', $r['courseCode']])->values();

        return ApiResponse::success([
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"], 'kind' => $kind, 'canManage' => $manage,
            'items' => $items,
            'options' => $manage ? [
                'rooms' => Room::where('status', 'aktif')->orderBy('code')->get(['id', 'code', 'name', 'capacity'])->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'capacity' => (int) $r->capacity])->all(),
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
        $start = $this->minutes($input['startTime']);
        $end = $this->minutes($input['endTime']);
        if ($end <= $start) {
            throw ValidationException::withMessages(['endTime' => 'Jam selesai harus setelah jam mulai.']);
        }
        if ($input['examDate'] < ClassMeeting::now()->format('Y-m-d')) {
            throw ValidationException::withMessages(['examDate' => 'Tanggal ujian tidak boleh di masa lalu.']);
        }

        return DB::transaction(function () use ($request, $id, $kind, $input, $start, $end) {
            $class = ClassOffering::with(['course', 'period'])->whereKey($id)->lockForUpdate()->firstOrFail();
            ProgramScope::hideUnlessManageable($request->user(), $class->study_program_id);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, jadwal ujian tidak bisa diubah.', 409, 'period_closed');
            }
            $room = null;
            if (! empty($input['roomId'])) {
                $room = Room::whereKey($input['roomId'])->where('status', 'aktif')->first()
                    ?? throw ValidationException::withMessages(['roomId' => 'Ruang tidak ditemukan atau tidak aktif.']);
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
                old: $old, new: $session->snapshot() + ['classId' => $class->id, 'kind' => $kind],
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
