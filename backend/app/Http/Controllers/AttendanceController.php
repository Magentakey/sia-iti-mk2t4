<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\Room;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\BillingRules;
use App\Support\MeetingChange;
use App\Support\MeetingPlanner;
use App\Support\ProgramScope;
use Carbon\CarbonImmutable;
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
        MeetingPlanner::sync($class);

        return ApiResponse::success($this->classPayload($class, $request->user()));
    }

    /**
     * Buka pertemuan. Dua cara: (1) dari slot jadwal tetap (`slotId`), hanya pada hari dan selama jam slot menurut jam
     * server; (2) pertemuan pengganti atau tambahan (`date`, `startTime`, `endTime`) pada tanggal dan jam pilihan dosen,
     * hari ini atau nanti. Urutan nomor selalu mengikuti urutan waktu (tidak boleh mendahului pertemuan sebelumnya).
     */
    public function open(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'slotId' => ['nullable', 'string', 'ulid'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'startTime' => ['nullable', 'date_format:H:i', 'required_with:date'],
            'endTime' => ['nullable', 'date_format:H:i', 'required_with:date'],
            'topic' => ['nullable', 'string', 'max:200'],
        ]);
        $custom = ! empty($input['date']);
        if ($custom === ! empty($input['slotId'])) {
            throw ValidationException::withMessages(['slotId' => 'Pilih slot jadwal, atau isi tanggal dan jam untuk pertemuan pengganti (salah satu).']);
        }

        return DB::transaction(function () use ($request, $id, $input, $custom) {
            $class = ClassOffering::with('period')->whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($request->user(), $class);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, pertemuan tidak bisa dibuka.', 409, 'period_closed');
            }

            $now = ClassMeeting::now();
            if ($custom) {
                $date = $input['date'];
                $start = $this->minutes($input['startTime']);
                $end = $this->minutes($input['endTime']);
                $label = 'pengganti';
                $this->assertWindow($date, $start, $end, $now);
            } else {
                $slot = ClassSchedule::where('class_id', $class->id)->find($input['slotId']);
                if (! $slot) {
                    throw ValidationException::withMessages(['slotId' => 'Slot bukan milik kelas ini.']);
                }
                if ($now->dayOfWeekIso !== $slot->day) {
                    throw ValidationException::withMessages(['slotId' => 'Hari ini bukan hari jadwal slot ini ('.ClassSchedule::DAYS[$slot->day].').']);
                }
                $minute = $now->hour * 60 + $now->minute;
                if ($minute < $slot->start_minute || $minute >= $slot->end_minute) {
                    throw ValidationException::withMessages(['slotId' => 'Pertemuan hanya bisa dibuka selama jam kuliah ('.ClassSchedule::clock($slot->start_minute).'-'.ClassSchedule::clock($slot->end_minute).').']);
                }
                $date = $now->format('Y-m-d');
                $start = $slot->start_minute;
                $end = $slot->end_minute;
                $label = $slot->label();
            }

            // Pertemuan terjadwal hari ini pada jam slot: dibuka, bukan dibuat baru.
            $planned = $custom ? null : ClassMeeting::where('class_id', $class->id)->where('is_planned', true)->whereDate('meeting_date', $date)->where('start_minute', $start)->first();
            if ($planned && $planned->opened_at === null && $planned->closed_at === null) {
                if ($planned->cancelled_at !== null) {
                    return $this->cancelled();
                }
                $planned->forceFill(['opened_at' => $now])->save();
                Audit::record(
                    'attendance.meeting.open', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $planned->id,
                    new: ['classId' => $class->id, 'number' => $planned->number, 'date' => $date, 'slot' => $label, 'extra' => false, 'time' => ClassSchedule::clock($planned->start_minute).'-'.ClassSchedule::clock($planned->end_minute)],
                );

                return ApiResponse::success($this->meetingPayload($planned->load('classOffering.course'), $request->user()), 'Pertemuan dibuka.', 201);
            }

            $key = $custom ? 'startTime' : 'slotId';
            if (ClassMeeting::where('class_id', $class->id)->whereDate('meeting_date', $date)->where('start_minute', $start)->exists()) {
                return ApiResponse::error('Pertemuan pada tanggal dan jam ini sudah ada.', 409, 'meeting_exists');
            }
            $number = (int) ClassMeeting::where('class_id', $class->id)->max('number') + 1;
            if ($number > ClassMeeting::MAX_PER_CLASS) {
                throw ValidationException::withMessages([$key => 'Pertemuan sudah mencapai maksimal '.ClassMeeting::MAX_PER_CLASS.'.']);
            }
            if (! $this->hasPlan($class->id)) {
                $this->assertOrder($class->id, $number, $date, $start, $end, $key);
            }
            $room = $custom ? null : $slot->room_id;
            $this->assertFree($class, $date, $start, $end, $room, null, $key);

            $meeting = ClassMeeting::create([
                'class_id' => $class->id, 'number' => $number, 'meeting_date' => $date,
                'start_minute' => $start, 'end_minute' => $end, 'is_extra' => $custom, 'room_id' => $room, 'opened_at' => $now,
                'topic' => isset($input['topic']) ? trim($input['topic']) ?: null : null,
                'created_by' => $request->user()->id,
            ]);
            Audit::record(
                'attendance.meeting.open', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                new: ['classId' => $class->id, 'number' => $number, 'date' => $date, 'slot' => $label, 'extra' => $custom, 'time' => ClassSchedule::clock($start).'-'.ClassSchedule::clock($end)],
            );

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Pertemuan dibuka.', 201);
        });
    }

    /**
     * Pindahkan tanggal, jam, dan ruang satu pertemuan. Pertemuan lain tidak ikut bergeser. Dosen pengampu juga boleh
     * memindah pertemuan terlewat atau yang sudah mulai (presensinya dihapus); Staf Akademik dan Staf Prodi (prodinya)
     * hanya yang belum punya presensi dan belum ditutup. Memindah pertemuan yang dibatalkan mengaktifkannya lagi.
     */
    public function reschedule(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i'],
            'roomId' => ['nullable', 'string', 'ulid'],
            'topic' => ['nullable', 'string', 'max:200'],
            'reason' => ['nullable', 'string', 'min:5', 'max:500'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $meeting = ClassMeeting::whereKey($id)->lockForUpdate()->firstOrFail();
            $class = ClassOffering::with(['course', 'period'])->findOrFail($meeting->class_id);
            $this->assertCanSchedule($request->user(), $class);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, pertemuan tidak bisa diubah.', 409, 'period_closed');
            }
            // Pertemuan yang sudah mulai atau lewat (mis. kelas Selasa tidak jadi berlangsung karena dosen sakit) boleh
            // dipindah. Status kembali ke semula (dijadwalkan) dan seluruh catatan presensinya dihapus. Bila ada catatan
            // hadir, izin, sakit, atau koreksi, alasan wajib dan ringkasan yang terhapus masuk audit log (R-01).
            $begun = $meeting->closed_at !== null || ClassMeeting::now()->greaterThanOrEqualTo($meeting->startsAt());
            $removed = Attendance::where('meeting_id', $meeting->id)->get();
            if ($request->user()->role !== Role::Dosen && ($meeting->closed_at !== null || $removed->isNotEmpty())) {
                return ApiResponse::error('Pertemuan sudah punya presensi. Hanya dosen pengampu yang bisa memindahkannya.', 409, 'meeting_started');
            }
            $real = $removed->contains(fn (Attendance $a) => $a->status !== 'alpa' || $a->correction_reason !== null);
            if ($real && trim((string) ($input['reason'] ?? '')) === '') {
                throw ValidationException::withMessages(['reason' => 'Pertemuan sudah punya presensi tercatat, alasan pemindahan wajib diisi (5-500 karakter).']);
            }

            $start = $this->minutes($input['startTime']);
            $end = $this->minutes($input['endTime']);
            $this->assertWindow($input['date'], $start, $end, ClassMeeting::now());
            $dup = ClassMeeting::where('class_id', $class->id)->where('id', '!=', $meeting->id)->whereDate('meeting_date', $input['date'])->where('start_minute', $start)->exists();
            if ($dup) {
                return ApiResponse::error('Pertemuan pada tanggal dan jam ini sudah ada.', 409, 'meeting_exists');
            }
            $roomId = $input['roomId'] ?? $meeting->room_id;
            if (! empty($input['roomId'])) {
                $room = Room::find($input['roomId']);
                if (! $room || $room->status !== 'aktif' || $room->capacity < $class->quota) {
                    throw ValidationException::withMessages(['roomId' => 'Ruang tidak ditemukan, tidak aktif, atau kapasitasnya kurang dari kuota kelas.']);
                }
            }
            // Kelas dengan pertemuan terjadwal: nomor tidak harus urut waktu (mis. Senin pindah ke Selasa minggu depan).
            $planned = $this->hasPlan($class->id);
            if (! $planned) {
                $this->assertOrder($class->id, $meeting->number, $input['date'], $start, $end, 'startTime', $meeting->id);
            } elseif (AcademicEvent::whereIn('kind', AcademicEvent::NO_CLASS)->where('start_date', '<=', $input['date'])->where('end_date', '>=', $input['date'])->exists()) {
                throw ValidationException::withMessages(['date' => 'Tanggal itu libur, tidak ada perkuliahan.']);
            }
            $this->assertFree($class, $input['date'], $start, $end, $roomId, $meeting->id, 'startTime');

            $oldDate = $meeting->meeting_date->format('Y-m-d');
            $old = ['date' => $oldDate, 'time' => ClassSchedule::clock($meeting->start_minute).'-'.ClassSchedule::clock($meeting->end_minute), 'roomId' => $meeting->room_id];
            $originalDate = $meeting->original_date?->format('Y-m-d') ?? $oldDate;
            $originalStart = $meeting->original_start_minute ?? $meeting->start_minute;
            $back = $originalDate === $input['date'] && $originalStart === $start;
            Attendance::where('meeting_id', $meeting->id)->delete();
            $meeting->forceFill([
                'closed_at' => null, 'opened_at' => null, 'cancelled_at' => null,
                'meeting_date' => $input['date'], 'start_minute' => $start, 'end_minute' => $end, 'room_id' => $roomId,
                'original_date' => $back ? null : $originalDate, 'original_start_minute' => $back ? null : $originalStart,
                'is_extra' => $meeting->is_planned ? false : true,
                'topic' => array_key_exists('topic', $input) ? (isset($input['topic']) ? trim($input['topic']) ?: null : null) : $meeting->topic,
            ])->save();
            Audit::record(
                'attendance.meeting.reschedule', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                old: $old + ['wasBegun' => $begun, 'removedAttendance' => $removed->countBy('status')->all(), 'reason' => $input['reason'] ?? null],
                new: ['date' => $input['date'], 'time' => ClassSchedule::clock($start).'-'.ClassSchedule::clock($end), 'roomId' => $roomId],
            );

            $changed = $old['date'] !== $input['date'] || $old['time'] !== ClassSchedule::clock($start).'-'.ClassSchedule::clock($end) || $old['roomId'] !== $roomId;
            $conflicts = $changed ? MeetingChange::rescheduled($meeting, $class, $old['date'].' '.$old['time'], $request->user()) : 0;

            return ApiResponse::success(
                $this->meetingPayload($meeting->load('classOffering.course'), $request->user()) + ['studentConflicts' => $conflicts],
                'Jadwal pertemuan diubah.',
            );
        });
    }

    /** Tandai satu pertemuan sebagai UTS atau UAS (atau lepas). Tiap kelas punya paling banyak satu UTS dan satu UAS. */
    public function exam(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['examType' => ['present', 'nullable', Rule::in(['uts', 'uas'])]]);

        return DB::transaction(function () use ($request, $id, $input) {
            $meeting = ClassMeeting::whereKey($id)->firstOrFail();
            $class = ClassOffering::with(['course', 'period'])->whereKey($meeting->class_id)->lockForUpdate()->firstOrFail();
            $this->assertCanSchedule($request->user(), $class);
            if ($class->period?->status === 'selesai') {
                return ApiResponse::error('Periode sudah selesai, pertemuan tidak bisa diubah.', 409, 'period_closed');
            }
            $type = $input['examType'];
            $old = $meeting->exam_type;
            $from = null;
            if ($type !== null) {
                $from = ClassMeeting::where('class_id', $class->id)->where('exam_type', $type)->where('id', '!=', $meeting->id)->first();
                $from?->forceFill(['exam_type' => null])->save();
            }
            $meeting->forceFill(['exam_type' => $type])->save();
            Audit::record(
                'attendance.meeting.exam', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $meeting->id,
                old: ['examType' => $old, 'fromNumber' => $from?->number], new: ['examType' => $type, 'number' => $meeting->number],
            );

            return ApiResponse::success($this->meetingPayload($meeting->load('classOffering.course'), $request->user()), 'Penanda ujian disimpan.');
        });
    }

    /**
     * Batalkan pertemuan yang belum mulai. Pertemuan terjadwal hanya ditandai dibatalkan (nomor 1-16 tetap utuh).
     * Pertemuan yang dibuka manual dihapus dan nomor sesudahnya turun satu.
     */
    public function cancel(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $meeting = ClassMeeting::whereKey($id)->lockForUpdate()->firstOrFail();
            $class = ClassOffering::findOrFail($meeting->class_id);
            $this->assertOwner($request->user(), $class);
            if (ClassMeeting::now()->greaterThanOrEqualTo($meeting->startsAt()) || $meeting->closed_at !== null) {
                return ApiResponse::error('Pertemuan sudah dimulai, tidak bisa dibatalkan.', 409, 'meeting_started');
            }
            if ($meeting->cancelled_at !== null) {
                return $this->cancelled();
            }

            $number = $meeting->number;
            $info = ['classId' => $class->id, 'number' => $number, 'date' => $meeting->meeting_date->format('Y-m-d')];
            if ($meeting->is_planned) {
                $meeting->forceFill(['cancelled_at' => ClassMeeting::now()])->save();
            } else {
                $meeting->delete();
                if (! $this->hasPlan($class->id)) {
                    foreach (ClassMeeting::where('class_id', $class->id)->where('number', '>', $number)->orderBy('number')->get() as $m) {
                        $m->forceFill(['number' => $m->number - 1])->save();
                    }
                }
            }
            Audit::record('attendance.meeting.cancel', actor: $request->user(), request: $request, objectType: 'class_meeting', objectId: $id, old: $info);
            MeetingChange::cancelled($class->load('course'), $info['number'], $info['date']);

            return ApiResponse::success(null, 'Pertemuan dibatalkan.');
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
            $meeting->forceFill(['opened_at' => $meeting->opened_at ?? ClassMeeting::now()])->save();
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
            $meeting->forceFill(['closed_at' => ClassMeeting::now(), 'opened_at' => $meeting->opened_at ?? ClassMeeting::now()])->save();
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
            if ($meeting->cancelled_at !== null) {
                return $this->cancelled();
            }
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
            if ($meeting->cancelled_at !== null) {
                return $this->cancelled();
            }
            if ($meeting->isLocked() && ! $meeting->isHeld()) {
                return ApiResponse::error('Pertemuan tidak terlaksana (tanpa presensi), tidak ada yang bisa dikoreksi.', 409, 'meeting_not_held');
            }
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

        // Penahanan ujian otomatis: presensi di bawah batas; tagihan belum lunas hanya terlihat oleh peran yang memang
        // boleh melihat status tagihan (Staf Akademik, Staf Prodi), tidak oleh Dosen atau Admin.
        $period = $class->period;
        $seeBilling = in_array($request->user()->role, [Role::StafAkademik, Role::StafProdi], true);

        $students = User::whereIn('id', $ids)->orderBy('name')->get(['id', 'name', 'identity_number'])->map(function (User $u) use ($stats, $period, $seeBilling) {
            $reasons = [];
            if ($stats[$u->id]['eligible'] === false) {
                $reasons[] = 'presensi';
            }
            if ($seeBilling && $period && BillingRules::blocksKrs($u, $period)) {
                $reasons[] = 'tagihan';
            }

            return [
                'studentId' => $u->id, 'studentName' => $u->name, 'studentIdentity' => $u->identity_number,
            ] + $stats[$u->id] + ['examAllowed' => $reasons === [], 'examBlockReasons' => $reasons];
        })->values()->all();

        return ApiResponse::success([
            'classId' => $class->id, 'courseCode' => $class->course?->code, 'courseName' => $class->course?->name, 'className' => $class->name,
            'minPercent' => Attendance::MIN_PERCENT,
            'finishedMeetings' => $meetings->filter(fn (ClassMeeting $m) => $m->isFinished())->count(),
            'examBlockedCount' => count(array_filter($students, fn ($r) => ! $r['examAllowed'])),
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
                'meetings' => $meetings->filter(fn (ClassMeeting $m) => $m->cancelled_at === null && ($m->isFinished() || $mine->has($m->id)))->map(fn (ClassMeeting $m) => [
                    'number' => $m->number, 'date' => $m->meeting_date->format('Y-m-d'),
                    'status' => $mine->has($m->id) ? $mine[$m->id]->status : 'alpa',
                    'ongoing' => ! $m->isFinished(),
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
        if ($meeting->cancelled_at !== null) {
            return $this->cancelled();
        }
        if ($meeting->isLocked()) {
            return $this->locked();
        }
        if ($meeting->closed_at === null && ClassMeeting::now()->lessThan($meeting->startsAt())) {
            return ApiResponse::error('Pertemuan belum dimulai ('.$meeting->startsAt()->format('d/m/Y H:i').').', 409, 'meeting_not_started');
        }
        if ($meeting->closed_at !== null) {
            return ApiResponse::error('Pertemuan sudah ditutup. Buka lagi bila perlu mengubah presensi.', 409, 'meeting_closed');
        }

        return null;
    }

    private function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }

    /** Jam selesai setelah mulai, tanggal tidak lampau, dan belum berakhir menurut jam server. */
    private function assertWindow(string $date, int $start, int $end, $now): void
    {
        if ($end <= $start) {
            throw ValidationException::withMessages(['endTime' => 'Jam selesai harus setelah jam mulai.']);
        }
        $endsAt = CarbonImmutable::parse($date, ClassMeeting::tz())->startOfDay()->addMinutes($end);
        if ($endsAt->lessThanOrEqualTo($now)) {
            throw ValidationException::withMessages(['date' => 'Tanggal dan jam sudah lewat. Presensi pertemuan lampau hanya lewat koreksi Staf Akademik.']);
        }
    }

    /** Nomor pertemuan mengikuti waktu: tidak boleh mendahului pertemuan sebelumnya atau melewati yang sesudahnya. */
    private function assertOrder(string $classId, int $number, string $date, int $start, int $end, string $key, ?string $exceptId = null): void
    {
        $tz = ClassMeeting::tz();
        $newStart = CarbonImmutable::parse($date, $tz)->startOfDay()->addMinutes($start);
        $newEnd = CarbonImmutable::parse($date, $tz)->startOfDay()->addMinutes($end);

        $prev = ClassMeeting::where('class_id', $classId)->where('number', '<', $number)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->orderByDesc('number')->first();
        if ($prev && $newStart->lessThan($prev->endsAt())) {
            throw ValidationException::withMessages([$key => "Pertemuan ke-$number tidak boleh lebih awal dari pertemuan ke-{$prev->number} (selesai ".$prev->endsAt()->format('d/m/Y H:i').').']);
        }
        $next = ClassMeeting::where('class_id', $classId)->where('number', '>', $number)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->orderBy('number')->first();
        if ($next && $newEnd->greaterThan($next->startsAt())) {
            throw ValidationException::withMessages([$key => "Pertemuan ke-$number tidak boleh melewati pertemuan ke-{$next->number} (mulai ".$next->startsAt()->format('d/m/Y H:i').').']);
        }
    }

    /**
     * Bentrok dinilai dari dosen dan ruang: waktu sama dengan ruang dan dosen berbeda boleh. Pertemuan nyata selalu
     * diperiksa; slot mingguan hanya untuk kelas lain yang belum punya pertemuan terjadwal.
     */
    private function assertFree(ClassOffering $class, string $date, int $start, int $end, ?string $roomId, ?string $exceptId, string $key): void
    {
        $lecturerMsg = 'Dosen sudah punya pertemuan atau kelas lain pada tanggal dan jam itu.';
        $roomMsg = 'Ruang sudah dipakai pada tanggal dan jam itu.';

        $meetings = ClassMeeting::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_meetings.class_id')
            ->whereDate('meeting_date', $date)->whereNull('cancelled_at')
            ->where('start_minute', '<', $end)->where('end_minute', '>', $start)
            ->when($exceptId, fn ($q) => $q->where('class_meetings.id', '!=', $exceptId))
            ->get(['class_meetings.room_id', 'c.lecturer_id']);

        $slots = ClassSchedule::query()
            ->join('class_offerings as c', 'c.id', '=', 'class_schedules.class_id')
            ->where('c.period_id', $class->period_id)->where('c.id', '!=', $class->id)
            ->where('day', CarbonImmutable::parse($date, ClassMeeting::tz())->dayOfWeekIso)
            ->where('start_minute', '<', $end)->where('end_minute', '>', $start)
            ->whereNotIn('c.id', ClassMeeting::where('is_planned', true)->select('class_id'))
            ->get(['class_schedules.room_id', 'c.lecturer_id']);

        foreach ($meetings->toBase()->merge($slots->toBase()) as $other) {
            if ($other->lecturer_id === $class->lecturer_id) {
                throw ValidationException::withMessages([$key => $lecturerMsg]);
            }
            if ($roomId !== null && $other->room_id === $roomId) {
                throw ValidationException::withMessages(['roomId' => $roomMsg]);
            }
        }
    }

    private function hasPlan(string $classId): bool
    {
        return ClassMeeting::where('class_id', $classId)->where('is_planned', true)->exists();
    }

    private function cancelled(): JsonResponse
    {
        return ApiResponse::error('Pertemuan dibatalkan. Ganti jadwalnya untuk mengaktifkan lagi.', 409, 'meeting_cancelled');
    }

    /** Siapa yang boleh mengubah jadwal pertemuan: dosen pengampu, Staf Akademik, Staf Prodi prodinya. */
    private function assertCanSchedule(User $user, ClassOffering $class): void
    {
        match ($user->role) {
            Role::Dosen => $this->assertOwner($user, $class),
            Role::StafProdi => ProgramScope::hideUnlessManageable($user, $class->study_program_id),
            Role::StafAkademik => null,
            default => abort(403),
        };
    }

    private function canSchedule(User $user, ClassOffering $class): bool
    {
        return match ($user->role) {
            Role::Dosen => $class->lecturer_id === $user->id,
            Role::StafAkademik, Role::StafProdi => true,   // cakupan prodi sudah diperiksa saat membaca
            default => false,
        };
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
            'topic' => $m->topic, 'extra' => (bool) $m->is_extra, 'state' => $m->state(), 'counts' => $this->counts($m),
            'planned' => (bool) $m->is_planned, 'examType' => $m->exam_type, 'roomId' => $m->room_id, 'roomCode' => $m->room?->code,
            'movedFrom' => $m->original_date === null ? null : ['date' => $m->original_date->format('Y-m-d'), 'startTime' => ClassSchedule::clock($m->original_start_minute)],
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
            'canReschedule' => $this->canSchedule($viewer, $class),
            'planned' => $this->hasPlan($class->id),
            'serverTime' => $now->toIso8601String(),
            'slots' => $slots->map(fn (ClassSchedule $s) => [
                'id' => $s->id, 'label' => $s->label(),
                // Slot yang bisa dibuka sekarang: hari dan jam cocok menurut jam server.
                'openNow' => $s->day === $now->dayOfWeekIso && $minute >= $s->start_minute && $minute < $s->end_minute,
            ])->all(),
            'meetings' => ClassMeeting::with('room')->where('class_id', $class->id)->orderBy('number')->get()->map(fn (ClassMeeting $m) => $this->item($m))->all(),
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
            'canReschedule' => $this->canSchedule($viewer, $class) && in_array($state, ['dijadwalkan', 'terlewat', 'dibatalkan'], true),
            'canClose' => $own && $state === 'terbuka',
            'canReopen' => $own && $state === 'ditutup',
            'canCorrect' => $viewer->role === Role::StafAkademik && $state === 'terkunci',
            'students' => $students,
        ];
    }
}
