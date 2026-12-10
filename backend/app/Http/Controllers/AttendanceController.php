<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\ProgramScope;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pertemuan dan presensi (T-02, E-01, I-01, R-01). Dosen pengampu membuka pertemuan selama jam slot jadwalnya,
 * mengisi presensi, boleh menutup lalu membuka lagi selama jam belum lewat. Setelah jam selesai (jam server)
 * presensi terkunci; perubahan hanya lewat koreksi Staf Akademik dengan alasan dan tercatat di audit.
 */
class AttendanceController extends Controller
{
    private const MAX_ENTRIES = 500;

    /** Daftar pertemuan satu kelas. */
    public function meetings(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with('course')->findOrFail($id);
        $this->assertCanSee($request->user(), $class);

        return ApiResponse::success($this->classPayload($class, $request->user()));
    }

    /** Buka pertemuan dari slot jadwal. Tanggal dan jam dari server: hanya hari slot, hanya selama jam slot. */
    public function open(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'slotId' => ['required', 'string', 'ulid'],
            'topic' => ['nullable', 'string', 'max:200'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $class = ClassOffering::with('period')->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, pertemuan tidak bisa dibuka.', 409, 'period_closed');
            }

            $slot = ClassSchedule::where('class_id', $class->id)->find($input['slotId']);
            if (! $slot) {
                throw ValidationException::withMessages(['slotId' => 'Slot bukan milik kelas ini.']);
            }

            $now = ClassMeeting::now();
            if ($now->dayOfWeekIso !== $slot->day) {
                throw ValidationException::withMessages(['slotId' => 'Hari ini bukan hari jadwal slot ini ('.ClassSchedule::DAYS[$slot->day].').']);
            }
            $minute = $now->hour * 60 + $now->minute;
            if ($minute < $slot->start_minute || $minute >= $slot->end_minute) {
                throw ValidationException::withMessages(['slotId' => 'Pertemuan hanya bisa dibuka selama jam kuliah ('.ClassSchedule::clock($slot->start_minute).'-'.ClassSchedule::clock($slot->end_minute).').']);
            }

            $date = $now->format('Y-m-d');
            if (ClassMeeting::where('class_id', $class->id)->whereDate('meeting_date', $date)->where('start_minute', $slot->start_minute)->exists()) {
                return ApiResponse::error('Pertemuan untuk slot ini hari ini sudah dibuka.', 409, 'meeting_exists');
            }
            $number = (int) ClassMeeting::where('class_id', $class->id)->max('number') + 1;
            if ($number > ClassMeeting::MAX_PER_CLASS) {
                throw ValidationException::withMessages(['slotId' => 'Pertemuan sudah mencapai maksimal '.ClassMeeting::MAX_PER_CLASS.'.']);
            }

            $meeting = ClassMeeting::create([
                'class_id' => $class->id, 'number' => $number, 'meeting_date' => $date,
                'start_minute' => $slot->start_minute, 'end_minute' => $slot->end_minute,
                'topic' => isset($input['topic']) ? trim($input['topic']) ?: null : null,
                'created_by' => $request->user()->id,
            ]);
            Audit::record(
                'attendance.meeting.open', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                new: ['classId' => $class->id, 'number' => $number, 'date' => $date, 'slot' => $slot->label()],
            );

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Pertemuan dibuka.', 201);
        });
    }

    /** Presensi satu pertemuan. */
    public function show(Request $request, string $id): JsonResponse
    {
        $meeting = ClassMeeting::with('classOffering.course')->findOrFail($id);
        $this->assertCanSee($request->user(), $meeting->classOffering);

        return ApiResponse::success($this->meetingPayload($meeting, $request->user()));
    }

    /** Isi atau ubah presensi (dosen pengampu, pertemuan terbuka dan jam belum lewat). */
    public function save(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'entries' => ['required', 'array', 'min:1', 'max:'.self::MAX_ENTRIES],
            'entries.*.studentId' => ['required', 'string', 'ulid'],
            'entries.*.status' => ['required', Rule::in(Attendance::STATUSES)],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $meeting = ClassMeeting::whereKey($id)->lockForUpdate()->firstOrFail();
            $class = ClassOffering::with('course')->findOrFail($meeting->class_id);
            $this->assertOwner($request->user(), $class);
            if ($blocked = $this->blockIfNotOpen($meeting)) {
                return $blocked;
            }

            $participants = AttendanceStats::participantIds($class)->flip();
            $errors = [];
            $seen = [];
            foreach ($input['entries'] as $i => $e) {
                if (! $participants->has($e['studentId'])) {
                    $errors["entries.$i.studentId"] = 'Mahasiswa bukan peserta kelas ini.';
                } elseif (isset($seen[$e['studentId']])) {
                    $errors["entries.$i.studentId"] = 'Mahasiswa muncul dua kali.';
                }
                $seen[$e['studentId']] = true;
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            foreach ($input['entries'] as $e) {
                Attendance::updateOrCreate(
                    ['meeting_id' => $meeting->id, 'student_id' => $e['studentId']],
                    ['status' => $e['status'], 'recorded_by' => $request->user()->id],
                );
            }
            Audit::record(
                'attendance.save', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                new: ['entries' => count($input['entries'])],
            );

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Presensi disimpan.');
        });
    }

    /** Tutup pertemuan: mahasiswa tanpa catatan dicatat alpa. Masih bisa dibuka lagi selama jam belum lewat. */
    public function close(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $meeting = ClassMeeting::whereKey($id)->lockForUpdate()->firstOrFail();
            $class = ClassOffering::with('course')->findOrFail($meeting->class_id);
            $this->assertOwner($request->user(), $class);
            if ($blocked = $this->blockIfNotOpen($meeting)) {
                return $blocked;
            }

            $have = Attendance::where('meeting_id', $meeting->id)->pluck('student_id')->flip();
            $filled = 0;
            foreach (AttendanceStats::participantIds($class) as $sid) {
                if (! $have->has($sid)) {
                    Attendance::create(['meeting_id' => $meeting->id, 'student_id' => $sid, 'status' => 'alpa', 'recorded_by' => $request->user()->id]);
                    $filled++;
                }
            }
            $meeting->forceFill(['closed_at' => ClassMeeting::now()])->save();
            Audit::record(
                'attendance.close', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                new: ['markedAlpa' => $filled],
            );

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Pertemuan ditutup.');
        });
    }

    /** Buka lagi pertemuan yang ditutup, selama jam kuliah belum lewat (mis. dosen lupa mengabsen). */
    public function reopen(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $meeting = ClassMeeting::whereKey($id)->lockForUpdate()->firstOrFail();
            $class = ClassOffering::with('course')->findOrFail($meeting->class_id);
            $this->assertOwner($request->user(), $class);
            if ($meeting->isLocked()) {
                return $this->locked();
            }
            if ($meeting->closed_at === null) {
                return ApiResponse::error('Pertemuan sudah terbuka.', 409, 'meeting_open');
            }

            $meeting->forceFill(['closed_at' => null])->save();
            Audit::record('attendance.reopen', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id);

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Pertemuan dibuka lagi.');
        });
    }

    /** Koreksi presensi setelah terkunci (Staf Akademik): alasan wajib, nilai lama dan baru masuk audit. */
    public function correct(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'studentId' => ['required', 'string', 'ulid'],
            'status' => ['required', Rule::in(Attendance::STATUSES)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Alasan minimal 5 karakter.']);
        }

        return DB::transaction(function () use ($request, $id, $input, $reason) {
            $meeting = ClassMeeting::whereKey($id)->lockForUpdate()->firstOrFail();
            $class = ClassOffering::with('course')->findOrFail($meeting->class_id);
            if (! $meeting->isLocked()) {
                return ApiResponse::error('Pertemuan belum selesai. Presensi diubah dosen pengampu, bukan lewat koreksi.', 409, 'meeting_open');
            }
            if (! AttendanceStats::participantIds($class)->contains($input['studentId'])) {
                throw ValidationException::withMessages(['studentId' => 'Mahasiswa bukan peserta kelas ini.']);
            }

            $row = Attendance::where('meeting_id', $meeting->id)->where('student_id', $input['studentId'])->first();
            $old = $row?->status ?? 'alpa';
            if ($old === $input['status']) {
                throw ValidationException::withMessages(['status' => 'Status sama dengan yang tercatat.']);
            }

            $values = ['status' => $input['status'], 'correction_reason' => $reason, 'corrected_by' => $request->user()->id, 'corrected_at' => now()];
            if ($row) {
                $row->forceFill($values)->save();
            } else {
                Attendance::create($values + ['meeting_id' => $meeting->id, 'student_id' => $input['studentId'], 'recorded_by' => $request->user()->id]);
            }
            Audit::record(
                'attendance.correction', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                old: ['studentId' => $input['studentId'], 'status' => $old], new: ['studentId' => $input['studentId'], 'status' => $input['status']], reason: $reason,
            );

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Koreksi presensi disimpan.');
        });
    }

    /** Rekap kehadiran kelas (nama, hitungan, persen, layak ujian). */
    public function summary(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with('course')->findOrFail($id);
        $this->assertCanSee($request->user(), $class);
        $meetings = ClassMeeting::where('class_id', $class->id)->get();
        $ids = AttendanceStats::participantIds($class);
        $stats = AttendanceStats::summarize($meetings, $ids);

        $students = User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'identity_number'])->map(fn (User $u) => [
            'studentId' => $u->id, 'studentName' => $u->name, 'studentIdentity' => $u->identity_number,
        ] + $stats[$u->id])->values()->all();

        return ApiResponse::success([
            'classId' => $class->id, 'courseCode' => $class->course?->code, 'courseName' => $class->course?->name, 'className' => $class->name,
            'minPercent' => Attendance::MIN_PERCENT,
            'finishedMeetings' => $meetings->filter(fn (ClassMeeting $m) => $m->isFinished())->count(),
            'students' => $students,
        ]);
    }

    /** Kehadiran saya per kelas pada periode aktif (atau periodId). */
    public function mine(Request $request): JsonResponse
    {
        $input = $request->validate(['periodId' => ['nullable', 'string', 'ulid']]);
        $period = isset($input['periodId']) ? AcademicPeriod::find($input['periodId']) : AcademicPeriod::where('status', 'aktif')->first();
        if (! $period) {
            return ApiResponse::success(['period' => null, 'minPercent' => Attendance::MIN_PERCENT, 'classes' => []]);
        }

        $me = $request->user();
        $classes = ClassOffering::with('course')
            ->where('period_id', $period->id)
            ->whereIn('id', DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')
                ->where('krs.student_id', $me->id)->where('krs.status', 'disetujui')->select('krs_items.class_id'))
            ->get()->sortBy(fn ($c) => $c->course?->code)->values();

        $rows = $classes->map(function (ClassOffering $c) use ($me) {
            $meetings = ClassMeeting::where('class_id', $c->id)->orderBy('number')->get();
            $stat = AttendanceStats::summarize($meetings, [$me->id])[$me->id];
            $mine = Attendance::whereIn('meeting_id', $meetings->pluck('id'))->where('student_id', $me->id)->get()->keyBy('meeting_id');

            return [
                'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name,
            ] + $stat + [
                'meetings' => $meetings->filter(fn (ClassMeeting $m) => $m->isFinished())->map(fn (ClassMeeting $m) => [
                    'number' => $m->number, 'date' => $m->meeting_date->format('Y-m-d'),
                    'status' => $mine->has($m->id) ? $mine[$m->id]->status : 'alpa',
                ])->values()->all(),
            ];
        })->all();

        return ApiResponse::success([
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"],
            'minPercent' => Attendance::MIN_PERCENT,
            'classes' => $rows,
        ]);
    }

    // ---- Bantu ----

    private function locked(): JsonResponse
    {
        return ApiResponse::error('Jam kuliah sudah lewat, presensi terkunci. Perubahan lewat koreksi Staf Akademik.', 409, 'meeting_locked');
    }

    /** Null bila pertemuan boleh diisi (terbuka dan jam belum lewat), kalau tidak respons 409. */
    private function blockIfNotOpen(ClassMeeting $meeting): ?JsonResponse
    {
        if ($meeting->isLocked()) {
            return $this->locked();
        }
        if ($meeting->closed_at !== null) {
            return ApiResponse::error('Pertemuan sudah ditutup. Buka lagi bila perlu mengubah presensi.', 409, 'meeting_closed');
        }

        return null;
    }

    private function assertOwner(User $user, ClassOffering $class): void
    {
        if ($class->lecturer_id !== $user->id) {
            throw new ModelNotFoundException;
        }
    }

    private function assertCanSee(User $user, ClassOffering $class): void
    {
        match ($user->role) {
            Role::Dosen => $this->assertOwner($user, $class),
            Role::StafProdi => ProgramScope::hideUnlessManageable($user, $class->study_program_id),
            default => null,
        };
    }

    private function counts(ClassMeeting $m): array
    {
        $c = Attendance::where('meeting_id', $m->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return collect(Attendance::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($c[$s] ?? 0)])->all();
    }

    private function item(ClassMeeting $m): array
    {
        return [
            'id' => $m->id, 'number' => $m->number, 'date' => $m->meeting_date->format('Y-m-d'),
            'startTime' => ClassSchedule::clock($m->start_minute), 'endTime' => ClassSchedule::clock($m->end_minute),
            'topic' => $m->topic, 'state' => $m->state(), 'counts' => $this->counts($m),
        ];
    }

    private function classPayload(ClassOffering $class, User $viewer): array
    {
        $now = ClassMeeting::now();
        $slots = ClassSchedule::where('class_id', $class->id)->orderBy('day')->orderBy('start_minute')->get();
        $minute = $now->hour * 60 + $now->minute;

        return [
            'classId' => $class->id, 'courseCode' => $class->course?->code, 'courseName' => $class->course?->name, 'className' => $class->name,
            'canManage' => $viewer->role === Role::Dosen && $class->lecturer_id === $viewer->id,
            'serverTime' => $now->toIso8601String(),
            'slots' => $slots->map(fn (ClassSchedule $s) => [
                'id' => $s->id, 'label' => $s->label(),
                // Slot yang bisa dibuka sekarang: hari dan jam cocok menurut jam server.
                'openNow' => $s->day === $now->dayOfWeekIso && $minute >= $s->start_minute && $minute < $s->end_minute,
            ])->all(),
            'meetings' => ClassMeeting::where('class_id', $class->id)->orderBy('number')->get()->map(fn (ClassMeeting $m) => $this->item($m))->all(),
        ];
    }

    private function meetingPayload(ClassMeeting $m, User $viewer): array
    {
        $class = $m->classOffering;
        $own = $viewer->role === Role::Dosen && $class->lecturer_id === $viewer->id;
        $records = Attendance::where('meeting_id', $m->id)->get()->keyBy('student_id');
        $students = User::whereIn('id', AttendanceStats::participantIds($class))->orderBy('name')->get(['id', 'name', 'identity_number'])
            ->map(fn (User $u) => [
                'studentId' => $u->id, 'studentName' => $u->name, 'studentIdentity' => $u->identity_number,
                'status' => $records->has($u->id) ? $records[$u->id]->status : null,
                'corrected' => $records->has($u->id) && $records[$u->id]->corrected_at !== null,
                'correctionReason' => $records->has($u->id) ? $records[$u->id]->correction_reason : null,
            ])->values()->all();
        $state = $m->state();

        return $this->item($m) + [
            'classId' => $class->id, 'courseCode' => $class->course?->code, 'courseName' => $class->course?->name, 'className' => $class->name,
            'canEdit' => $own && $state === 'terbuka',
            'canClose' => $own && $state === 'terbuka',
            'canReopen' => $own && $state === 'ditutup',
            'canCorrect' => $viewer->role === Role::StafAkademik && $state === 'terkunci',
            'students' => $students,
        ];
    }
}
