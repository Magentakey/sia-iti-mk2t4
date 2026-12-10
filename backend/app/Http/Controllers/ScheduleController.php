<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Krs;
use App\Models\Room;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\ProgramScope;
use App\Support\ScheduleRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleController extends Controller
{
    private const MAX_SLOTS = 6;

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
            $fresh = ClassSchedule::with('room')->where('class_id', $class->id)->orderBy('day')->orderBy('start_minute')->get();

            Audit::record(
                'class_schedule.update', actor: $request->user(), request: $request, objectType: 'class_offering', objectId: $class->id,
                old: ['slots' => $old->map(fn ($s) => $s->label().' @'.$s->room_id)->all()],
                new: ['slots' => $fresh->map(fn ($s) => $s->label().' @'.$s->room_id)->all()],
            );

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

        $start = $period->class_start_at->copy()->startOfDay();
        $end = $period->class_end_at->copy()->startOfDay();
        $off = [];
        foreach (AcademicEvent::whereIn('kind', AcademicEvent::NO_CLASS)->where('end_date', '>=', $start->toDateString())->where('start_date', '<=', $end->toDateString())->get() as $e) {
            for ($d = $e->start_date->copy(); $d->lte($e->end_date); $d->addDay()) {
                $off[$d->toDateString()] = true;
            }
        }

        $entries = [];
        foreach ($classes as $c) {
            $occurrences = [];
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                if (isset($off[$d->toDateString()])) {
                    continue;
                }
                foreach ($c->schedules as $s) {
                    if ($s->day === $d->dayOfWeekIso) {
                        $occurrences[] = [$d->toDateString(), $s->start_minute, $s];
                    }
                }
            }
            usort($occurrences, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            foreach (array_slice($occurrences, 0, ClassMeeting::MAX_PER_CLASS) as $i => [$date, , $s]) {
                $entries[] = [
                    'classId' => $c->id, 'number' => $i + 1, 'date' => $date,
                    'startTime' => ClassSchedule::clock($s->start_minute), 'endTime' => ClassSchedule::clock($s->end_minute),
                    'roomCode' => $s->room?->code, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name,
                    'className' => $c->name, 'lecturerName' => $c->lecturer?->name, 'krsStatus' => $krsStatus[$c->id] ?? null,
                ];
            }
        }
        usort($entries, fn ($a, $b) => [$a['date'], $a['startTime']] <=> [$b['date'], $b['startTime']]);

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
