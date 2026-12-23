<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use App\Models\ExamSession;
use App\Models\Room;
use App\Models\RoomLoan;
use App\Models\RoomRequest;
use App\Models\StudyProgram;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\ProgramScope;
use App\Support\ScheduleRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ruang dan lab. Pemilik ruang: satu prodi, atau kosong (umum). Staf Prodi mengelola ruang prodinya dan ruang umum,
 * Staf Akademik ruang umum, Admin semuanya. Ruang prodi lain ditolak 403 dengan petunjuk menghubungi Staf Prodi pemilik.
 */
class RoomController extends Controller
{
    private const FIELDS = ['code', 'name', 'capacity', 'type', 'study_program_id', 'status'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(['aktif', 'nonaktif'])],
            'type' => ['sometimes', Rule::in(['teori', 'lab'])],
            'studyProgramId' => ['sometimes', 'string', 'max:26'],
            'owned' => ['sometimes', 'boolean'],
            'classId' => ['sometimes', 'string', 'ulid'],
        ]);

        $query = Listing::search(Room::with('studyProgram:id,code'), ['code', 'name'], $request->query('q'));
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->query('type')) {
            $query->where('type', $request->query('type'));
        }
        if ($request->boolean('owned')) {
            $query->whereNotNull('study_program_id'); // hanya ruang milik prodi (yang perlu dipinjam)
        }
        $forClass = null;
        if ($classId = $request->query('classId')) {
            $forClass = $this->usableFor($request->user(), $classId, $query);
        }
        if ($owner = $request->query('studyProgramId')) {
            // "umum" = ruang tanpa pemilik; selain itu id prodi pemilik.
            $owner === 'umum' ? $query->whereNull('study_program_id') : $query->where('study_program_id', $owner);
        }

        return Listing::respond($query->orderBy('code')->paginate(Listing::perPage($request)), function (Room $r) use ($forClass) {
            // Untuk daftar per kelas: alasan ruang perlu diajukan dulu (pemilik ruang bukan prodi kelas), null bila langsung bisa dipakai.
            $need = $forClass ? ScheduleRules::roomOwnerMismatch($r, $forClass) : null;

            return $this->item($r) + ($forClass ? ['needsRequest' => $need !== null, 'requestReason' => $need] : []);
        });
    }

    /**
     * Batasi daftar ke ruang yang aktif dan muat kuota kelas; ruang prodi lain ikut tampil dan ditandai
     * needsRequest bila belum ada pinjaman disetujui untuk kelas itu. Aturan tanggal
     * dan bentrok tetap diputuskan saat memindah. Dosen hanya untuk kelas yang ia ampu.
     */
    private function usableFor($user, string $classId, $query): ClassOffering
    {
        $class = ClassOffering::with('course')->findOrFail($classId);
        match ($user->role) {
            Role::Dosen => $class->lecturer_id === $user->id ? null : abort(404),
            Role::StafProdi => ProgramScope::hideUnlessManageable($user, $class->study_program_id),
            Role::StafAkademik => null,
            default => abort(403),
        };
        // Ruang prodi lain ikut tampil, bertanda needsRequest: dipakai lewat pengajuan atau pinjaman yang disetujui staf pemilik.
        $query->where('status', 'aktif')->where('capacity', '>=', $class->quota);

        return $class;
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(Room::with('studyProgram:id,code')->findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $user = $request->user();

        if ($user->role === Role::StafProdi) {
            // Tanpa pemilik di permintaan: ruang prodinya sendiri. Boleh juga umum (null) atau prodinya sendiri; prodi lain ditolak.
            if (! array_key_exists('study_program_id', $data)) {
                $data['study_program_id'] = $user->study_program_id;
            }
            $this->assertOwnerAllowed($user, $data['study_program_id']);
        } else {
            $data['study_program_id'] ??= null;
        }

        $room = Room::create($data);

        Audit::record('room.create', actor: $user, request: $request, objectType: 'room', objectId: $room->id, new: $room->only(self::FIELDS));

        return ApiResponse::success($this->item($room->load('studyProgram:id,code')), 'Ruang ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $room = Room::with('studyProgram:id,code')->findOrFail($id);
        $user = $request->user();
        $this->assertCanManage($user, $room);
        $data = $this->validated($request, $room);
        $old = $room->only(self::FIELDS);

        if (array_key_exists('study_program_id', $data) && $data['study_program_id'] !== $room->study_program_id) {
            $this->assertCanChangeOwner($user, $room);
        }

        $room->update($data);

        Audit::record('room.update', actor: $user, request: $request, objectType: 'room', objectId: $room->id, old: $old, new: $room->only(self::FIELDS));

        return ApiResponse::success($this->item($room->load('studyProgram:id,code')), 'Ruang diperbarui.');
    }

    private const COLUMNS = ['k.code as course_code', 'k.name as course_name', 'c.name as class_name', 'c.id as class_id', 'u.name as lecturer_name', 'p.code as program_code'];

    private function joined($q, string $table)
    {
        return $q->join('class_offerings as c', 'c.id', '=', "$table.class_id")
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.lecturer_id')
            ->leftJoin('study_programs as p', 'p.id', '=', 'c.study_program_id');
    }

    /**
     * Jadwal satu ruang, urut tanggal lalu jam. Sumbernya: pertemuan (`kuliah`), ujian, jadwal mingguan kelas yang belum
     * punya pertemuan terjadwal (`mingguan`), dan pinjaman disetujui yang bertanggal (`pinjaman`, jam dari jadwal mingguan
     * kelas bila ada, kalau tidak tanpa jam). Bawaan satu hari (hari ini); `days` 2-7 menampilkan beberapa hari berturut-turut
     * sejak `date` dan berpaginasi (page, perPage).
     */
    public function day(Request $request, string $id): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d'], 'days' => ['sometimes', 'regex:/^(all|[1-9]|[12][0-9]|30)$/'], 'page' => ['sometimes', 'integer', 'min:1'], 'perPage' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $room = Room::with('studyProgram:id,code')->findOrFail($id);
        $date = $request->query('date', ClassMeeting::now()->format('Y-m-d'));
        $all = $request->query('days') === 'all';
        $classEnd = AcademicPeriod::where('status', 'aktif')->first()?->class_end_at?->format('Y-m-d');
        if ($all) {
            // Semua: sampai akhir perkuliahan periode aktif, atau ujian/kegiatan terakhir di ruang ini; paling lama setahun.
            $last = max(array_filter([
                $date, $classEnd,
                substr((string) ExamSession::where('room_id', $room->id)->max('exam_date'), 0, 10),
                substr((string) RoomRequest::where('room_id', $room->id)->where('status', RoomRequest::DISETUJUI)->max('date'), 0, 10),
            ]));
            $days = min(366, (int) CarbonImmutable::parse($date)->diffInDays(CarbonImmutable::parse($last)) + 1);
        } else {
            $days = (int) $request->query('days', 1);
        }
        $to = CarbonImmutable::parse($date)->addDays($days - 1)->format('Y-m-d');
        $window = collect(range(0, $days - 1))->map(fn (int $i) => CarbonImmutable::parse($date)->addDays($i));

        $meetings = $this->joined(ClassMeeting::query(), 'class_meetings')
            ->where('class_meetings.room_id', $room->id)->whereDate('class_meetings.meeting_date', '>=', $date)->whereDate('class_meetings.meeting_date', '<=', $to)->whereNull('class_meetings.cancelled_at')
            ->get(array_merge(['class_meetings.number', 'class_meetings.meeting_date as entry_date', 'class_meetings.start_minute', 'class_meetings.end_minute'], self::COLUMNS))
            ->map(fn ($m) => ['kind' => 'kuliah', 'label' => "Pertemuan {$m->number}", 'startMinute' => (int) $m->start_minute, 'endMinute' => (int) $m->end_minute] + $this->entry($m));

        $exams = $this->joined(ExamSession::query(), 'exam_sessions')
            ->where('exam_sessions.room_id', $room->id)->whereDate('exam_sessions.exam_date', '>=', $date)->whereDate('exam_sessions.exam_date', '<=', $to)
            ->get(array_merge(['exam_sessions.kind', 'exam_sessions.exam_date as entry_date', 'exam_sessions.start_minute', 'exam_sessions.end_minute'], self::COLUMNS))
            ->map(fn ($e) => ['kind' => 'ujian', 'label' => strtoupper($e->kind), 'startMinute' => (int) $e->start_minute, 'endMinute' => (int) $e->end_minute] + $this->entry($e));

        $entries = $meetings->concat($exams)->concat($this->weekly($room, $all && $classEnd ? $window->filter(fn ($d) => $d->format('Y-m-d') <= $classEnd)->values() : $window, $date, $to))->concat($this->loans($room, $window, $date, $to))->concat($this->events($room, $date, $to))
            ->sortBy([['date', 'asc'], ['startMinute', 'asc']])->values()
            ->map(fn (array $e) => ['startTime' => $e['startMinute'] >= 0 ? ClassSchedule::clock($e['startMinute']) : null, 'endTime' => $e['endMinute'] >= 0 ? ClassSchedule::clock($e['endMinute']) : null] + array_diff_key($e, ['startMinute' => 0, 'endMinute' => 0]))
            ->all();

        if ($days === 1) {
            return ApiResponse::success(['room' => $this->item($room), 'date' => $date, 'entries' => $entries]);
        }
        $page = (int) $request->query('page', 1);
        $perPage = Listing::perPage($request);
        $meta = ['page' => $page, 'perPage' => $perPage, 'total' => count($entries), 'totalPages' => max(1, (int) ceil(count($entries) / $perPage))];

        return ApiResponse::success(['room' => $this->item($room), 'date' => $date, 'to' => $to, 'days' => $days, 'entries' => array_slice($entries, ($page - 1) * $perPage, $perPage)], 'OK', 200, $meta);
    }

    /** Kegiatan disetujui (peminjaman ruang oleh mahasiswa atau dosen) pada jendela ini. */
    private function events(Room $room, string $from, string $to)
    {
        return RoomRequest::with('requester:id,name')->where('room_id', $room->id)->where('status', RoomRequest::DISETUJUI)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)->get()
            ->map(fn (RoomRequest $r) => [
                'kind' => 'kegiatan', 'label' => 'Kegiatan', 'startMinute' => $r->start_minute, 'endMinute' => $r->end_minute,
                'date' => $r->date->format('Y-m-d'), 'classId' => null, 'courseCode' => null, 'courseName' => $r->title,
                'className' => null, 'lecturerName' => $r->requester?->name, 'programCode' => null,
            ]);
    }

    /**
     * Jadwal mingguan kelas di ruang ini (periode aktif, kelas tanpa pertemuan terjadwal). Satu kemunculan dilewati bila
     * kelas punya pertemuan pada jam itu (sudah tampil sebagai kuliah, atau dibatalkan) atau pertemuan itu dipindah dari
     * tanggal tersebut, atau kelas sedang meminjam ruang lain pada tanggal itu.
     */
    private function weekly(Room $room, $window, string $from, string $to)
    {
        $slots = $this->joined(ClassSchedule::query(), 'class_schedules')
            ->join('academic_periods as ap', 'ap.id', '=', 'c.period_id')->where('ap.status', 'aktif')
            ->where('class_schedules.room_id', $room->id)
            ->whereNotIn('c.id', ClassMeeting::where('is_planned', true)->select('class_id'))
            ->get(array_merge(['class_schedules.day', 'class_schedules.start_minute', 'class_schedules.end_minute'], self::COLUMNS));
        if ($slots->isEmpty()) {
            return collect();
        }
        $ids = $slots->pluck('class_id')->unique()->all();
        $existing = ClassMeeting::whereIn('class_id', $ids)
            ->where(fn ($q) => $q->whereBetween('meeting_date', [$from, $to])->orWhereBetween('original_date', [$from, $to]))
            ->get(['class_id', 'meeting_date', 'start_minute', 'end_minute', 'original_date']);
        $away = RoomLoan::where('status', 'disetujui')->where('room_id', '!=', $room->id)->whereIn('class_id', $ids)->get()->reject(fn (RoomLoan $l) => $l->isAll());

        $out = collect();
        foreach ($window as $d) {
            $ymd = $d->format('Y-m-d');
            foreach ($slots->where('day', $d->dayOfWeekIso) as $s) {
                $taken = $existing->contains(fn ($m) => $m->class_id === $s->class_id && (
                    (CarbonImmutable::parse($m->meeting_date)->format('Y-m-d') === $ymd && $m->start_minute < $s->end_minute && $m->end_minute > $s->start_minute)
                    || ($m->original_date !== null && CarbonImmutable::parse($m->original_date)->format('Y-m-d') === $ymd)));
                $borrowing = $away->contains(fn (RoomLoan $l) => $l->class_id === $s->class_id && $l->coversDate($ymd));
                if (! $taken && ! $borrowing) {
                    $out->push(['kind' => 'mingguan', 'label' => 'Jadwal mingguan', 'startMinute' => (int) $s->start_minute, 'endMinute' => (int) $s->end_minute] + $this->entry($s, $ymd));
                }
            }
        }

        return $out;
    }

    /**
     * Pinjaman disetujui yang bertanggal dan memuat tanggal di jendela ini, kecuali kelasnya sudah punya pertemuan pada
     * tanggal itu (pertemuan itulah yang tampil). Jam dari jadwal mingguan kelas pada hari itu; tanpa jadwal mingguan
     * tampil tanpa jam. Pinjaman semua tanggal hanya izin memakai ruang dan tidak ditampilkan.
     */
    private function loans(Room $room, $window, string $from, string $to)
    {
        $loans = $this->joined(RoomLoan::query(), 'room_loans')
            ->where('room_loans.status', 'disetujui')->where('room_loans.room_id', $room->id)
            ->get(array_merge(['room_loans.*'], self::COLUMNS))
            ->reject(fn (RoomLoan $l) => $l->isAll());
        if ($loans->isEmpty()) {
            return collect();
        }
        $ids = $loans->pluck('class_id')->unique()->all();
        $slots = ClassSchedule::whereIn('class_id', $ids)->get()->groupBy('class_id');
        $held = ClassMeeting::whereIn('class_id', $ids)->whereBetween('meeting_date', [$from, $to])->get(['class_id', 'meeting_date']);

        $out = collect();
        foreach ($window as $d) {
            $ymd = $d->format('Y-m-d');
            foreach ($loans as $l) {
                if (! $l->coversDate($ymd) || $held->contains(fn ($m) => $m->class_id === $l->class_id && CarbonImmutable::parse($m->meeting_date)->format('Y-m-d') === $ymd)) {
                    continue;
                }
                $base = ['kind' => 'pinjaman', 'label' => 'Pinjam ruang'];
                $daySlots = ($slots->get($l->class_id) ?? collect())->where('day', $d->dayOfWeekIso);
                if ($daySlots->isEmpty()) {
                    $out->push($base + ['startMinute' => -1, 'endMinute' => -1] + $this->entry($l, $ymd));
                }
                foreach ($daySlots as $s) {
                    $out->push($base + ['startMinute' => (int) $s->start_minute, 'endMinute' => (int) $s->end_minute] + $this->entry($l, $ymd));
                }
            }
        }

        return $out;
    }

    private function entry($row, ?string $date = null): array
    {
        return [
            'date' => $date ?? CarbonImmutable::parse($row->entry_date)->format('Y-m-d'),
            'classId' => $row->class_id, 'courseCode' => $row->course_code, 'courseName' => $row->course_name,
            'className' => $row->class_name, 'lecturerName' => $row->lecturer_name, 'programCode' => $row->program_code,
        ];
    }

    /** Admin semua ruang; Staf Akademik ruang umum; Staf Prodi ruang umum dan ruang prodinya. */
    private function assertCanManage($user, Room $room): void
    {
        $owned = $room->study_program_id !== null;
        $ok = match ($user->role) {
            Role::Admin => true,
            Role::StafAkademik => ! $owned,
            Role::StafProdi => ! $owned || ($user->study_program_id !== null && $room->study_program_id === $user->study_program_id),
            default => false,
        };
        if (! $ok) {
            $code = $room->studyProgram?->code ?? 'pemilik';
            throw new HttpResponseException(ApiResponse::error("Ruang {$room->code} milik prodi {$code}. Hubungi Staf Prodi {$code}.", 403, 'forbidden'));
        }
    }

    /** Ganti pemilik: Admin bebas; Staf Akademik hanya menandai ruang umum sebagai milik prodi; Staf Prodi tidak. */
    private function assertCanChangeOwner($user, Room $room): void
    {
        $ok = $user->role === Role::Admin || ($user->role === Role::StafAkademik && $room->study_program_id === null);
        if (! $ok) {
            throw new HttpResponseException(ApiResponse::error('Pemilik ruang hanya dapat diubah Admin atau Staf Akademik (untuk ruang umum).', 403, 'forbidden'));
        }
    }

    private function assertOwnerAllowed($user, ?string $owner): void
    {
        if ($owner !== null && $owner !== $user->study_program_id) {
            throw new HttpResponseException(ApiResponse::error('Staf Prodi hanya boleh membuat ruang prodinya sendiri atau ruang umum.', 403, 'forbidden'));
        }
    }

    private function validated(Request $request, ?Room $current = null): array
    {
        $required = $current ? 'sometimes' : 'required';
        $data = $request->validate([
            'code' => [$required, 'string', 'regex:/^[A-Za-z0-9_.-]{1,20}$/', Rule::unique('rooms', 'code')->ignore($current?->id)],
            'name' => [$required, 'string', 'max:100'],
            'capacity' => [$required, 'integer', 'min:1', 'max:1000'],
            'type' => ['sometimes', Rule::in(['teori', 'lab'])],
            'studyProgramId' => ['sometimes', 'nullable', 'string', 'ulid'],
            'status' => ['sometimes', Rule::in(['aktif', 'nonaktif'])],
        ]);

        if (array_key_exists('studyProgramId', $data)) {
            if ($data['studyProgramId'] !== null && ! StudyProgram::whereKey($data['studyProgramId'])->exists()) {
                throw ValidationException::withMessages(['studyProgramId' => 'Program studi tidak ditemukan.']);
            }
            $data['study_program_id'] = $data['studyProgramId'];
            unset($data['studyProgramId']);
        }

        return $data;
    }

    private function item(Room $r): array
    {
        return [
            'id' => $r->id, 'code' => $r->code, 'name' => $r->name, 'capacity' => $r->capacity, 'type' => $r->type,
            'studyProgramId' => $r->study_program_id, 'studyProgramCode' => $r->studyProgram?->code, 'status' => $r->status,
        ];
    }
}
