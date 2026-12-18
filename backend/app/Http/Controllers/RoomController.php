<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassMeeting;
use App\Models\ClassSchedule;
use App\Models\ExamSession;
use App\Models\Room;
use App\Models\StudyProgram;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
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
        if ($owner = $request->query('studyProgramId')) {
            // "umum" = ruang tanpa pemilik; selain itu id prodi pemilik.
            $owner === 'umum' ? $query->whereNull('study_program_id') : $query->where('study_program_id', $owner);
        }

        return Listing::respond($query->orderBy('code')->paginate(Listing::perPage($request)), fn (Room $r) => $this->item($r));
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

    /** Jadwal satu ruang pada satu tanggal: kuliah atau pertemuan dan ujian, urut jam. Bawaan hari ini. */
    public function day(Request $request, string $id): JsonResponse
    {
        $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $room = Room::with('studyProgram:id,code')->findOrFail($id);
        $date = $request->query('date', ClassMeeting::now()->format('Y-m-d'));

        $columns = ['k.code as course_code', 'k.name as course_name', 'c.name as class_name', 'c.id as class_id', 'u.name as lecturer_name', 'p.code as program_code'];
        $join = fn ($q, string $table) => $q->join('class_offerings as c', 'c.id', '=', "$table.class_id")
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->leftJoin('users as u', 'u.id', '=', 'c.lecturer_id')
            ->leftJoin('study_programs as p', 'p.id', '=', 'c.study_program_id');

        $meetings = $join(ClassMeeting::query(), 'class_meetings')
            ->where('class_meetings.room_id', $room->id)->whereDate('class_meetings.meeting_date', $date)->whereNull('class_meetings.cancelled_at')
            ->get(array_merge(['class_meetings.number', 'class_meetings.start_minute', 'class_meetings.end_minute'], $columns))
            ->map(fn ($m) => ['kind' => 'kuliah', 'label' => "Pertemuan {$m->number}", 'startMinute' => (int) $m->start_minute, 'endMinute' => (int) $m->end_minute] + $this->entry($m));

        $exams = $join(ExamSession::query(), 'exam_sessions')
            ->where('exam_sessions.room_id', $room->id)->whereDate('exam_sessions.exam_date', $date)
            ->get(array_merge(['exam_sessions.kind', 'exam_sessions.start_minute', 'exam_sessions.end_minute'], $columns))
            ->map(fn ($e) => ['kind' => 'ujian', 'label' => strtoupper($e->kind), 'startMinute' => (int) $e->start_minute, 'endMinute' => (int) $e->end_minute] + $this->entry($e));

        $entries = $meetings->concat($exams)->sortBy('startMinute')->values()
            ->map(fn (array $e) => ['startTime' => ClassSchedule::clock($e['startMinute']), 'endTime' => ClassSchedule::clock($e['endMinute'])] + array_diff_key($e, ['startMinute' => 0, 'endMinute' => 0]))
            ->all();

        return ApiResponse::success(['room' => $this->item($room), 'date' => $date, 'entries' => $entries]);
    }

    private function entry($row): array
    {
        return [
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
