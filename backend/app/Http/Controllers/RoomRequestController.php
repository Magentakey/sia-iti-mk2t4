<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassMeeting;
use App\Models\ClassSchedule;
use App\Models\Room;
use App\Models\RoomRequest;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\ScheduleConflict;
use App\Support\ScheduleRules;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Peminjaman ruang untuk kegiatan oleh mahasiswa, dosen, dan staf (di luar jadwal kelas). Semua ruang aktif bisa diajukan;
 * yang memutuskan hanya staf pemilik ruang: Staf Prodi prodi pemilik, atau Staf Akademik untuk ruang umum. Pesan
 * bentrok menyebut kelas atau kegiatan yang memakai ruang dan jamnya. Kegiatan disetujui tampil di jadwal ruang
 * dan ikut dihitung sebagai bentrok saat kelas memindah pertemuan (ScheduleConflict).
 */
class RoomRequestController extends Controller
{
    private const WITH = ['room.studyProgram', 'requester:id,name,role', 'decider:id,name', 'meeting.classOffering.course'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diajukan', 'disetujui', 'ditolak', 'dibatalkan', 'dicabut'])], 'mine' => ['sometimes', 'boolean']]);
        $user = $request->user();
        $mine = $request->boolean('mine');

        $page = RoomRequest::with(self::WITH)
            // Staf: pengajuan untuk ruang yang ia putuskan, ditambah pengajuannya sendiri; mine=1 hanya pengajuannya sendiri.
            ->when(! $mine && $user->role === Role::StafProdi, fn ($q) => $q->where(fn ($w) => $w->whereHas('room', fn ($r) => $r->where('study_program_id', $user->study_program_id))->orWhere('requested_by', $user->id)))
            ->when(! $mine && $user->role === Role::StafAkademik, fn ($q) => $q->where(fn ($w) => $w->whereHas('room', fn ($r) => $r->whereNull('study_program_id'))->orWhere('requested_by', $user->id)))
            ->when($mine || in_array($user->role, [Role::Mahasiswa, Role::Dosen], true), fn ($q) => $q->where('requested_by', $user->id))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('date')->orderByDesc('id')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (RoomRequest $r) => $this->item($r, $user));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'roomId' => ['required', 'string', 'ulid', Rule::exists('rooms', 'id')],
            'title' => ['required', 'string', 'min:3', 'max:150'],
            'date' => ['required', 'date_format:Y-m-d'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i'],
            'participants' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'meetingId' => ['sometimes', 'nullable', 'string', 'ulid'],
        ]);
        $user = $request->user();
        // Pertemuan yang ruangnya mau diganti (dari form ganti ruang): hanya pertemuan kelas yang diampu pengaju.
        $meetingId = null;
        if (! empty($input['meetingId'])) {
            // Dosen: kelas yang diampu; Staf Prodi: kelas prodinya; Staf Akademik: semua kelas.
            $scope = match ($user->role) {
                Role::Dosen => fn ($c) => $c->where('lecturer_id', $user->id),
                Role::StafProdi => fn ($c) => $c->where('study_program_id', $user->study_program_id),
                Role::StafAkademik => fn ($c) => $c,
                default => fn ($c) => $c->whereRaw('1 = 0'),
            };
            $meetingId = ClassMeeting::whereKey($input['meetingId'])->whereHas('classOffering', $scope)->value('id')
                ?? throw ValidationException::withMessages(['meetingId' => 'Pertemuan tidak ditemukan atau di luar kewenangan Anda.']);
        }
        $room = Room::with('studyProgram')->findOrFail($input['roomId']);
        $start = ScheduleRules::minutes($input['startTime']);
        $end = ScheduleRules::minutes($input['endTime']);

        if ($end <= $start) {
            throw ValidationException::withMessages(['endTime' => 'Jam selesai harus setelah jam mulai.']);
        }
        if ($input['date'] < ClassMeeting::now()->format('Y-m-d')) {
            throw ValidationException::withMessages(['date' => 'Tanggal sudah lewat.']);
        }
        if ($room->status !== 'aktif') {
            throw ValidationException::withMessages(['roomId' => 'Ruang tidak aktif.']);
        }
        if ($this->canDecide($user, $room)) {
            throw ValidationException::withMessages(['roomId' => "Ruang {$room->code} bisa Anda atur langsung, tidak perlu pengajuan."]);
        }
        if (! empty($input['participants']) && $input['participants'] > $room->capacity) {
            throw ValidationException::withMessages(['participants' => "Peserta melebihi kapasitas ruang {$room->code} ({$room->capacity})."]);
        }
        if ($busy = ScheduleConflict::roomBusy($room->id, $input['date'], $start, $end)) {
            throw ValidationException::withMessages(['roomId' => $busy]);
        }
        $dup = RoomRequest::where('requested_by', $user->id)->where('room_id', $room->id)->whereIn('status', ['diajukan', 'disetujui'])
            ->whereDate('date', $input['date'])->where('start_minute', '<', $end)->where('end_minute', '>', $start)->exists();
        if ($dup) {
            throw ValidationException::withMessages(['roomId' => 'Anda sudah punya pengajuan aktif untuk ruang ini pada jam yang beririsan.']);
        }

        $row = DB::transaction(function () use ($input, $user, $room, $start, $end, $meetingId) {
            $row = RoomRequest::create([
                'room_id' => $room->id, 'requested_by' => $user->id, 'meeting_id' => $meetingId, 'title' => trim($input['title']), 'date' => $input['date'],
                'start_minute' => $start, 'end_minute' => $end, 'participants' => $input['participants'] ?? null,
                'reason' => $input['reason'], 'status' => RoomRequest::DIAJUKAN,
            ]);
            Notifier::send($this->approvers($room), 'ruang', 'Pengajuan pinjam ruang kegiatan',
                "{$user->name} mengajukan ruang {$room->code} untuk \"{$row->title}\" pada {$input['date']} {$input['startTime']}-{$input['endTime']}.", '/akademik/peminjaman-ruang');

            return $row;
        });
        Audit::record('room_request.create', actor: $user, request: $request, objectType: 'room_request', objectId: $row->id, new: ['room_id' => $room->id, 'date' => $input['date']]);

        return ApiResponse::success($this->item($row->load(self::WITH), $user), 'Pengajuan ruang dikirim.', 201);
    }

    /** Pengaju membatalkan pengajuannya yang belum diputuskan atau sudah disetujui tetapi belum lewat. */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        return DB::transaction(function () use ($id, $user, $request) {
            $row = RoomRequest::whereKey($id)->where('requested_by', $user->id)->lockForUpdate()->firstOrFail();
            if (! in_array($row->status, ['diajukan', 'disetujui'], true) || $this->ended($row)) {
                return ApiResponse::error('Pengajuan ini tidak bisa dibatalkan.', 409, 'invalid_status');
            }
            $old = $row->status;
            $row->update(['status' => 'dibatalkan']);
            Audit::record('room_request.cancel', actor: $user, request: $request, objectType: 'room_request', objectId: $row->id, old: ['status' => $old], new: ['status' => 'dibatalkan']);

            return ApiResponse::success($this->item($row->load(self::WITH), $user), 'Pengajuan dibatalkan.');
        });
    }

    /**
     * Terapkan pengajuan yang disetujui ke pertemuan tertaut: pertemuan dipindah ke tanggal, jam, dan ruang pengajuan lewat aturan ganti jadwal yang sama
     * (PATCH /class-meetings/{id}), jadi bentrok, kapasitas, dan notifikasi mahasiswa ikut berlaku.
     */
    public function apply(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $row = RoomRequest::with(self::WITH)->whereKey($id)->where('requested_by', $user->id)->firstOrFail();
        $meeting = $row->meeting;
        if ($row->status !== RoomRequest::DISETUJUI || $meeting === null) {
            return ApiResponse::error('Pengajuan ini belum bisa diterapkan ke pertemuan.', 409, 'invalid_status');
        }
        if ($this->applied($row)) {
            return ApiResponse::error('Pertemuan ini sudah memakai ruang, tanggal, dan jam pengajuan ini.', 409, 'already_applied');
        }
        if ($this->ended($row)) {
            return ApiResponse::error('Waktu pengajuan sudah lewat.', 409, 'invalid_status');
        }
        // Pertemuan dipindah ke tanggal, jam, dan ruang yang diajukan (izin hanya berlaku untuk periode itu).
        $inner = Request::create('/', 'PATCH', [
            'date' => $row->date->format('Y-m-d'), 'startTime' => ClassSchedule::clock($row->start_minute),
            'endTime' => ClassSchedule::clock($row->end_minute), 'roomId' => $row->room_id,
        ]);
        $inner->setUserResolver(fn () => $user);
        $res = app(AttendanceController::class)->reschedule($inner, $meeting->id);
        if ($res->getStatusCode() !== 200) {
            return $res;
        }

        return ApiResponse::success($this->item($row->refresh()->load(self::WITH), $user), 'Pertemuan dipindah ke ruang dan jadwal pengajuan.');
    }

    /** Staf pemilik ruang: setuju atau tolak (dari diajukan), cabut (dari disetujui). Selain pemilik: 404. */
    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', Rule::in(['setuju', 'tolak', 'cabut'])],
            'note' => ['required_if:decision,tolak,cabut', 'nullable', 'string', 'max:500'],
        ]);
        $user = $request->user();

        return DB::transaction(function () use ($id, $input, $user, $request) {
            $row = RoomRequest::with(['room', 'requester:id,name'])->whereKey($id)->lockForUpdate()->firstOrFail();
            if (! $this->canDecide($user, $row->room) || $row->requested_by === $user->id) {   // pengaju tidak memutuskan pengajuannya sendiri
                throw new ModelNotFoundException;
            }
            $need = $input['decision'] === 'cabut' ? RoomRequest::DISETUJUI : RoomRequest::DIAJUKAN;
            if ($row->status !== $need) {
                return ApiResponse::error('Status pengajuan tidak memungkinkan aksi ini.', 409, 'invalid_status');
            }
            if ($input['decision'] === 'setuju') {
                if ($this->ended($row)) {
                    throw ValidationException::withMessages(['decision' => 'Waktu kegiatan sudah lewat.']);
                }
                if ($busy = ScheduleConflict::roomBusy($row->room_id, $row->date->format('Y-m-d'), $row->start_minute, $row->end_minute, $row->id)) {
                    throw ValidationException::withMessages(['decision' => $busy]);
                }
            }
            $status = ['setuju' => 'disetujui', 'tolak' => 'ditolak', 'cabut' => 'dicabut'][$input['decision']];
            $old = $row->status;
            $row->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $input['note'] ?? null]);
            // Disetujui dan tertaut ke pertemuan: pertemuan langsung dipindah ke ruang, tanggal, dan jam pengajuan atas nama pengaju.
            $auto = $status === 'disetujui' && $row->meeting_id ? $this->autoApply($row->refresh()->load('meeting'), User::find($row->requested_by)) : null;
            $hint = match (true) {
                $auto === true => ' Pertemuan sudah dipindah otomatis ke ruang ini.',
                is_string($auto) => " Belum bisa dipindah otomatis: {$auto} Buka Pengajuan lalu tekan Terapkan ke pertemuan.",
                default => '',
            };
            Notifier::send($row->requested_by, 'ruang', 'Pengajuan ruang '.$status, Str::limit("Pengajuan ruang {$row->room->code} untuk \"{$row->title}\" {$status}.".($row->decision_note ? " Catatan: {$row->decision_note}" : '').$hint, 450), '/pengajuan');
            Audit::record('room_request.'.$status, actor: $user, request: $request, objectType: 'room_request', objectId: $row->id, old: ['status' => $old], new: ['status' => $status]);

            $msg = 'Pengajuan ruang '.$status.'.'.($auto === true ? ' Pertemuan langsung dipindah ke ruang dan jadwal pengajuan.' : (is_string($auto) ? ' Pertemuan belum bisa dipindah otomatis; pengaju bisa menekan Terapkan ke pertemuan.' : ''));

            return ApiResponse::success($this->item($row->refresh()->load(self::WITH), $user), $msg);
        });
    }

    /** Pindahkan pertemuan tertaut ke ruang, tanggal, dan jam pengajuan. true bila berhasil, teks alasan bila gagal, null bila tidak perlu. */
    private function autoApply(RoomRequest $row, ?User $actor): bool|string|null
    {
        $meeting = $row->meeting;
        if ($actor === null || $meeting === null || $this->applied($row) || $this->ended($row)) {
            return null;
        }
        $inner = Request::create('/', 'PATCH', [
            'date' => $row->date->format('Y-m-d'), 'startTime' => ClassSchedule::clock($row->start_minute),
            'endTime' => ClassSchedule::clock($row->end_minute), 'roomId' => $row->room_id,
        ]);
        $inner->setUserResolver(fn () => $actor);
        try {
            $res = app(AttendanceController::class)->reschedule($inner, $meeting->id);
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }

        return $res->getStatusCode() === 200 ? true : (string) ($res->getData(true)['message'] ?? 'Pertemuan tidak bisa dipindah.');
    }

    /** Pemutus: Staf Prodi prodi pemilik ruang; Staf Akademik untuk ruang umum. */
    private function canDecide(User $user, Room $room): bool
    {
        return match ($user->role) {
            Role::StafProdi => $room->study_program_id !== null && $room->study_program_id === $user->study_program_id,
            Role::StafAkademik => $room->study_program_id === null,
            default => false,
        };
    }

    private function approvers(Room $room)
    {
        return $room->study_program_id === null
            ? Notifier::everyone([Role::StafAkademik->value])
            : User::where('role', Role::StafProdi->value)->where('status', 'aktif')->where('study_program_id', $room->study_program_id)->pluck('id');
    }

    /** Pertemuan tertaut sudah berada di ruang, tanggal, dan jam pengajuan ini. */
    private function applied(RoomRequest $r): bool
    {
        $m = $r->meeting;

        return $m !== null && $m->room_id === $r->room_id && $m->meeting_date->format('Y-m-d') === $r->date->format('Y-m-d')
            && $m->start_minute >= $r->start_minute && $m->end_minute <= $r->end_minute;
    }

    private function ended(RoomRequest $r): bool
    {
        return $r->date->copy()->startOfDay()->addMinutes($r->end_minute)->shiftTimezone(ClassMeeting::tz())->lessThanOrEqualTo(ClassMeeting::now());
    }

    private function item(RoomRequest $r, User $user): array
    {
        return [
            'id' => $r->id, 'roomId' => $r->room_id, 'roomCode' => $r->room?->code, 'roomName' => $r->room?->name,
            'ownerCode' => $r->room?->studyProgram?->code, 'title' => $r->title, 'date' => $r->date->format('Y-m-d'),
            'startTime' => ClassSchedule::clock($r->start_minute), 'endTime' => ClassSchedule::clock($r->end_minute),
            'participants' => $r->participants, 'reason' => $r->reason, 'status' => $r->status,
            'requesterName' => $r->requester?->name, 'requesterRole' => $r->requester?->role?->value,
            'decidedByName' => $r->decider?->name, 'decisionNote' => $r->decision_note, 'createdAt' => $r->created_at?->toIso8601String(),
            'meetingId' => $r->meeting_id,
            'meetingLabel' => $r->meeting ? "{$r->meeting->classOffering?->course?->code} kelas {$r->meeting->classOffering?->name} pertemuan {$r->meeting->number}" : null,
            'applied' => $this->applied($r),
            'canApply' => $r->requested_by === $user->id && $r->status === RoomRequest::DISETUJUI && $r->meeting !== null && ! $this->applied($r) && ! $this->ended($r),
            'canCancel' => $r->requested_by === $user->id && in_array($r->status, ['diajukan', 'disetujui'], true) && ! $this->ended($r),
            'canDecide' => $r->room !== null && $r->requested_by !== $user->id && $this->canDecide($user, $r->room) && in_array($r->status, ['diajukan', 'disetujui'], true),
        ];
    }
}
