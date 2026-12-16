<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Krs;
use App\Models\MeetingComment;
use App\Models\Room;
use App\Support\AcademicTimetable;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\LearningSchedule;
use App\Support\MeetingChange;
use App\Support\MeetingPlanner;
use App\Support\ProgramScope;
use App\Support\ScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    private const MAX_SLOTS = 1;

    /** Jadwal satu kelas. Mahasiswa hanya kelas prodinya (404 bila di luar). */
    public function show(Request $request, string $id): JsonResponse
    {
        $class = ClassOffering::with('schedules.room')->findOrFail($id);
        if ($request->user()->role === Role::Mahasiswa) {
            ProgramScope::hideUnlessReadable($request->user(), $class->study_program_id);
        }

        return ApiResponse::success(['classId' => $class->id, 'slots' => $class->schedules->map(fn ($s) => self::slot($s))->all()]);
    }

    /** Ganti seluruh jadwal kelas secara atomik (Staf Akademik, Staf Prodi prodinya). */
    public function replace(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'slots' => ['present', 'array', 'max:'.self::MAX_SLOTS],
            'slots.*.day' => ['required', 'integer', 'between:1,7'],
            'slots.*.startTime' => ['required', 'string'],
            'slots.*.endTime' => ['required', 'string'],
            'slots.*.roomId' => ['required', 'string', 'ulid'],
        ]);

        $slots = [];
        $errors = [];
        $rooms = Room::whereIn('id', collect($input['slots'])->pluck('roomId'))->get()->keyBy('id');
        foreach ($input['slots'] as $i => $s) {
            $start = ScheduleRules::minutes($s['startTime']);
            $end = ScheduleRules::minutes($s['endTime']);
            if ($start === null) {
                $errors["slots.$i.startTime"] = 'Format jam HH:MM.';
            }
            if ($end === null) {
                $errors["slots.$i.endTime"] = 'Format jam HH:MM.';
            }
            if ($start !== null && $end !== null && $end <= $start) {
                $errors["slots.$i.endTime"] = 'Jam selesai harus setelah jam mulai.';
            }
            if (! $rooms->has($s['roomId'])) {
                $errors["slots.$i.roomId"] = 'Ruang tidak ditemukan.';
            }
            if ($errors === []) {
                $slots[] = ['day' => (int) $s['day'], 'start' => $start, 'end' => $end, 'room' => $rooms[$s['roomId']]];
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $result = DB::transaction(function () use ($request, $id, $slots) {
            $class = ClassOffering::with('period')->findOrFail($id);
            ProgramScope::hideUnlessManageable($request->user(), $class->study_program_id);

            if ($class->period->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, jadwal tidak dapat diubah.', 409, 'period_closed');
            }

            ScheduleRules::lockPeriod($class->period_id);
            $class->refresh();

            $old = ClassSchedule::where('class_id', $class->id)->get();
            $oldKey = $old->map(fn ($s) => "{$s->day}-{$s->start_minute}-{$s->end_minute}")->sort()->values()->all();
            $newKey = collect($slots)->map(fn ($s) => "{$s['day']}-{$s['start']}-{$s['end']}")->sort()->values()->all();

            // Hari, jam, dan ruang boleh diubah kapan saja (dosen sakit, ruang berubah, dst). Bila kelas sudah ditahan KRS,
            // jadwal baru tidak boleh bentrok dengan kelas lain di KRS mahasiswa pemilihnya (cek dilakukan server).
            ScheduleRules::assertSlots($class, $slots);

            if ($oldKey !== $newKey && ScheduleRules::heldInKrs($class->id) && ScheduleRules::conflictsWithHeldKrs($class->id, $slots)) {
                return ApiResponse::error('Jadwal bentrok dengan kelas lain pada KRS mahasiswa yang sudah memilih kelas ini.', 409, 'class_in_use');
            }

            ClassSchedule::where('class_id', $class->id)->delete();
            foreach ($slots as $s) {
                ClassSchedule::create(['class_id' => $class->id, 'day' => $s['day'], 'start_minute' => $s['start'], 'end_minute' => $s['end'], 'room_id' => $s['room']->id]);
            }
            // Pertemuan yang belum tersentuh mengikuti jadwal baru; yang sudah dipindah atau diisi tetap.
            MeetingPlanner::sync($class);
            $changed = $old->map(fn ($s) => $s->label().' @'.$s->room_id)->sort()->values()->all()
                !== ClassSchedule::where('class_id', $class->id)->get()->map(fn ($s) => $s->label().' @'.$s->room_id)->sort()->values()->all();
            if ($changed) {
                // Melempar kesalahan membatalkan seluruh transaksi, jadwal lama tetap.
                ScheduleRules::assertNoClashWithMovedMeetings($class);
            }
            $fresh = ClassSchedule::with('room')->where('class_id', $class->id)->orderBy('day')->orderBy('start_minute')->get();

            Audit::record(
                'class_schedule.update', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id,
                old: ['slots' => $old->map(fn ($s) => $s->label().' @'.$s->room_id)->all()],
                new: ['slots' => $fresh->map(fn ($s) => $s->label().' @'.$s->room_id)->all()],
            );

            if ($changed && $old->isNotEmpty() && $fresh->isNotEmpty()) {
                MeetingChange::weekly($class->load('course'), $fresh->map(fn ($s) => $s->label().' ruang '.$s->room?->code)->implode(', '));
            }

            return ApiResponse::success(['classId' => $class->id, 'slots' => $fresh->map(fn ($s) => self::slot($s))->all()], 'Jadwal disimpan.');
        });

        return $result;
    }

    /**
     * Jadwal saya. Mahasiswa: kelas pada KRS yang menahan kursi (diajukan sampai disetujui) di periode aktif atau
     * periode pilihan; Dosen: kelas yang ia ampu.
     */
    public function mine(Request $request): JsonResponse
    {
        $request->validate(['periodId' => ['sometimes', 'string', 'ulid']]);
        $user = $request->user();
        $period = $request->query('periodId')
            ? AcademicPeriod::findOrFail($request->query('periodId'))
            : AcademicPeriod::where('status', 'aktif')->first();

        if ($period === null) {
            return ApiResponse::success(['period' => null, 'entries' => []]);
        }

        $krsStatus = [];
        if ($user->role === Role::Mahasiswa) {
            $krs = Krs::where('student_id', $user->id)->where('period_id', $period->id)->whereIn('status', Krs::HOLDING)->first();
            $classIds = $krs ? DB::table('krs_items')->where('krs_id', $krs->id)->pluck('class_id')->all() : [];
            foreach ($classIds as $cid) {
                $krsStatus[$cid] = $krs->status;
            }
            $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])->whereIn('id', $classIds)->get();
        } else {
            $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])
                ->where('period_id', $period->id)->where('lecturer_id', $user->id)->get();
        }

        $entries = [];
        foreach ($classes as $c) {
            foreach ($c->schedules as $s) {
                $entries[] = [
                    'classId' => $c->id,
                    'courseCode' => $c->course?->code,
                    'courseName' => $c->course?->name,
                    'className' => $c->name,
                    'lecturerName' => $c->lecturer?->name,
                    'krsStatus' => $krsStatus[$c->id] ?? null,
                ] + self::slot($s);
            }
        }
        usort($entries, fn ($a, $b) => [$a['day'], $a['startTime']] <=> [$b['day'], $b['startTime']]);

        return ApiResponse::success(['period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"], 'entries' => $entries]);
    }

    /**
     * Jadwal seluruh akademik (Staf Akademik): satu minggu, atau seluruh bentrok satu periode (onlyClashes=1).
     * Bentrok selalu dihitung dari semua kelas, filter hanya menyaring yang ditampilkan.
     */
    public function academic(Request $request): JsonResponse
    {
        $q = $request->validate([
            'week' => ['sometimes', 'date_format:Y-m-d'],
            'day' => ['sometimes', 'integer', 'between:1,7'],
            'programId' => ['sometimes', 'string', 'ulid'],
            'roomId' => ['sometimes', 'string', 'ulid'],
            'lecturerId' => ['sometimes', 'string', 'ulid'],
            'onlyClashes' => ['sometimes', 'boolean'],
        ]);
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'week' => null, 'items' => [], 'clashCount' => 0, 'options' => ['programs' => [], 'rooms' => [], 'lecturers' => []]]);
        }

        $all = collect(AcademicTimetable::build($period));
        $today = ClassMeeting::now()->toDateString();
        $anchor = $q['week'] ?? max($today, $period->class_start_at?->toDateString() ?? $today);
        $from = CarbonImmutable::parse($anchor)->startOfWeek(CarbonImmutable::MONDAY);
        $to = $from->addDays(6);
        $only = (bool) ($q['onlyClashes'] ?? false);

        $items = $all
            ->when($only, fn ($c) => $c->filter(fn ($i) => $i['clashes'] !== []), fn ($c) => $c->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->when(isset($q['day']), fn ($c) => $c->filter(fn ($i) => CarbonImmutable::parse($i['date'])->dayOfWeekIso === (int) $q['day']))
            ->when(isset($q['programId']), fn ($c) => $c->where('programId', $q['programId']))
            ->when(isset($q['roomId']), fn ($c) => $c->where('roomId', $q['roomId']))
            ->when(isset($q['lecturerId']), fn ($c) => $c->where('lecturerId', $q['lecturerId']))
            ->values();
        $options = fn (string $id, string $label) => $all->whereNotNull($id)->unique($id)->sortBy($label)
            ->map(fn ($i) => ['id' => $i[$id], 'label' => $i[$label]])->values();

        return ApiResponse::success([
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"],
            'week' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'items' => $items,
            // Jumlah pertemuan yang bentrok sepanjang periode, tanpa filter.
            'clashCount' => $all->filter(fn ($i) => $i['clashes'] !== [])->count(),
            'options' => [
                'programs' => $options('programId', 'programCode'),
                'rooms' => $options('roomId', 'roomCode'),
                'lecturers' => $options('lecturerId', 'lecturerName'),
            ],
        ]);
    }

    /**
     * Jadwal pembelajaran: rencana pertemuan 1 sampai 16 setiap kelas pada periode (tanggal, jam, ruang). Dihitung
     * server dari slot mingguan kelas, rentang perkuliahan periode (`class_start_at` sampai `class_end_at`), dan jadwal
     * akademik: tanggal berjenis libur atau cuti bersama dilewati dan tidak menghabiskan nomor pertemuan. Tiap
     * kemunculan slot dalam seminggu adalah satu pertemuan. Mahasiswa: kelas pada KRS yang diajukan atau disetujui
     * periode itu; Dosen: kelas yang diampu. Mengulang mata kuliah memakai kelas periode ini, bukan periode lama.
     */
    public function learning(Request $request): JsonResponse
    {
        $request->validate(['periodId' => ['sometimes', 'string', 'ulid']]);
        $user = $request->user();
        $period = $request->query('periodId')
            ? AcademicPeriod::findOrFail($request->query('periodId'))
            : AcademicPeriod::where('status', 'aktif')->first();

        if ($period === null) {
            return ApiResponse::success(['period' => null, 'entries' => []]);
        }
        $info = ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}",
            'classStartAt' => $period->class_start_at?->toDateString(), 'classEndAt' => $period->class_end_at?->toDateString()];
        if ($period->class_start_at === null || $period->class_end_at === null) {
            return ApiResponse::success(['period' => $info, 'entries' => []]);
        }

        $krsStatus = [];
        if ($user->role === Role::Mahasiswa) {
            $krs = Krs::where('student_id', $user->id)->where('period_id', $period->id)->whereIn('status', Krs::HOLDING)->first();
            $classIds = $krs ? DB::table('krs_items')->where('krs_id', $krs->id)->pluck('class_id')->all() : [];
            foreach ($classIds as $cid) {
                $krsStatus[$cid] = $krs->status;
            }
            $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])->whereIn('id', $classIds)->get();
        } else {
            $classes = ClassOffering::with(['course', 'lecturer', 'schedules.room'])
                ->where('period_id', $period->id)->where('lecturer_id', $user->id)->get();
        }

        $entries = LearningSchedule::entries($classes, $period, $krsStatus);
        if ($user->role === Role::Mahasiswa) {
            $entries = LearningSchedule::markConflicts($entries);
        }

        // Jumlah seluruh komentar tiap pertemuan (semua penulis), satu query untuk semua kelas.
        $counts = MeetingComment::whereIn('class_id', $classes->pluck('id'))->groupBy('class_id', 'number')
            ->selectRaw('class_id, number, count(*) as total')->get()->mapWithKeys(fn ($r) => [$r->class_id.'|'.$r->number => (int) $r->total]);
        $entries = array_map(fn ($e) => $e + ['commentCount' => $counts[$e['classId'].'|'.$e['number']] ?? 0], $entries);

        return ApiResponse::success(['period' => $info, 'entries' => $entries]);
    }

    public static function slot(ClassSchedule $s): array
    {
        return [
            'id' => $s->id,
            'day' => $s->day,
            'dayLabel' => ClassSchedule::DAYS[$s->day],
            'startTime' => ClassSchedule::clock($s->start_minute),
            'endTime' => ClassSchedule::clock($s->end_minute),
            'roomId' => $s->room_id,
            'roomCode' => $s->room?->code,
            'roomName' => $s->room?->name,
        ];
    }
}
