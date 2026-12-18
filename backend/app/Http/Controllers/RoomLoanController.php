<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Room;
use App\Models\RoomLoan;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\ProgramScope;
use App\Support\RoomLoanSchedule;
use App\Support\ScheduleRules;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Peminjaman ruang milik prodi oleh kelas prodi lain (atau kelas gabungan). Staf Akademik dan Staf Prodi (kelas prodinya)
 * mengajukan; hanya Staf Prodi pemilik ruang yang memutuskan dan boleh mencabut pinjaman yang sudah disetujui
 * (prioritas ruang ada pada pemiliknya). Pinjaman disetujui membuat kelas itu boleh memakai ruang tersebut: untuk semua
 * tanggal (jadwal mingguan, pindah ruang pertemuan, jadwal ujian), atau hanya satu tanggal, rentang tanggal, atau
 * tanggal tertentu yang tidak berurutan (pindah ruang pertemuan dan ujian pada tanggal itu saja; jadwal mingguan tetap
 * di ruang asal). Saat disetujui, pertemuan kelas yang belum dimulai dan tercakup otomatis dipindah ke ruang itu; saat
 * dicabut, yang dipindah otomatis dikembalikan (RoomLoanSchedule).
 */
class RoomLoanController extends Controller
{
    private const WITH = ['room.studyProgram', 'classOffering.course', 'classOffering.period', 'classOffering.studyProgram', 'requester:id,name', 'decider:id,name'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(['diajukan', 'disetujui', 'ditolak', 'dibatalkan', 'dicabut'])],
            'roomId' => ['sometimes', 'string', 'ulid'],
            'classId' => ['sometimes', 'string', 'ulid'],
        ]);
        $user = $request->user();

        $page = RoomLoan::with(self::WITH)
            ->when($user->role === Role::StafProdi, function ($q) use ($user) {
                $own = $user->study_program_id;
                $q->where(fn ($w) => $w->whereHas('room', fn ($r) => $r->where('study_program_id', $own))
                    ->orWhereHas('classOffering', fn ($c) => $c->where('study_program_id', $own))
                    ->orWhereHas('requester', fn ($u) => $u->where('study_program_id', $own)));
            })
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('roomId'), fn ($q, $v) => $q->where('room_id', $v))
            ->when($request->query('classId'), fn ($q, $v) => $q->where('class_id', $v))
            ->orderByRaw("CASE status WHEN 'diajukan' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (RoomLoan $l) => $this->item($l, $user));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'classId' => ['required', 'string', 'ulid', Rule::exists('class_offerings', 'id')],
            'roomId' => ['required', 'string', 'ulid', Rule::exists('rooms', 'id')],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            // Tanpa tanggal = semua tanggal. dateFrom saja = satu tanggal; dateFrom + dateTo = rentang; dates = tanggal tertentu.
            'dateFrom' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'dateTo' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'dates' => ['sometimes', 'nullable', 'array', 'min:1', 'max:31'],
            'dates.*' => ['date_format:Y-m-d', 'distinct'],
        ]);
        [$from, $to, $dates] = $this->scope($input);
        $user = $request->user();
        $class = ClassOffering::with(['course', 'period', 'studyProgram'])->findOrFail($input['classId']);
        $room = Room::with('studyProgram')->findOrFail($input['roomId']);

        // Staf Prodi hanya untuk kelas prodinya; kelas gabungan dan kelas prodi lain dijawab 404.
        if ($user->role === Role::StafProdi) {
            ProgramScope::hideUnlessManageable($user, $class->study_program_id);
        }
        if ($class->period->status === 'selesai') {
            throw ValidationException::withMessages(['classId' => 'Periode kelas sudah selesai.']);
        }
        if ($room->status !== 'aktif') {
            throw ValidationException::withMessages(['roomId' => 'Ruang tidak aktif.']);
        }
        if ($room->study_program_id === null) {
            throw ValidationException::withMessages(['roomId' => 'Ruang umum tidak perlu dipinjam.']);
        }
        if (ScheduleRules::roomOwnerMismatch($room, $class) === null) {
            throw ValidationException::withMessages(['roomId' => 'Kelas ini sudah boleh memakai ruang tersebut.']);
        }
        $active = RoomLoan::where('class_id', $class->id)->where('room_id', $room->id)->whereIn('status', ['diajukan', 'disetujui'])->get();
        $probe = new RoomLoan(['date_from' => $from, 'date_to' => $to, 'dates' => $dates]);
        foreach ($active as $a) {
            if ($a->overlaps($probe)) {
                throw ValidationException::withMessages(['roomId' => 'Sudah ada pengajuan aktif untuk kelas dan ruang ini pada tanggal yang sama.']);
            }
        }

        $loan = DB::transaction(function () use ($input, $user, $class, $room, $from, $to, $dates, $probe) {
            $loan = RoomLoan::create(['room_id' => $room->id, 'class_id' => $class->id, 'requested_by' => $user->id, 'reason' => $input['reason'], 'status' => RoomLoan::DIAJUKAN, 'date_from' => $from, 'date_to' => $to, 'dates' => $dates]);
            $owners = User::where('role', Role::StafProdi->value)->where('study_program_id', $room->study_program_id)->pluck('id');
            Notifier::send($owners, 'ruang', 'Permintaan pinjam ruang', "Kelas {$class->course?->code} {$class->name} meminta memakai ruang {$room->code} (".$probe->scopeLabel().').', '/akademik/peminjaman-ruang');

            return $loan;
        });

        Audit::record('room_loan.create', actor: $user, request: $request, objectType: 'room_loan', objectId: $loan->id, new: ['room_id' => $room->id, 'class_id' => $class->id]);

        return ApiResponse::success($this->item($loan->load(self::WITH), $user), 'Permintaan pinjam ruang diajukan.', 201);
    }

    /** Staf Prodi pemilik ruang: setuju atau tolak (dari diajukan), cabut (dari disetujui). Selain pemilik: 404. */
    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'decision' => ['required', Rule::in(['setuju', 'tolak', 'cabut'])],
            'note' => ['required_if:decision,tolak,cabut', 'nullable', 'string', 'max:500'],
        ]);
        $user = $request->user();

        $result = DB::transaction(function () use ($id, $input, $user, $request) {
            $loan = RoomLoan::with(['room', 'classOffering.course'])->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($user->study_program_id === null || $user->study_program_id !== $loan->room->study_program_id) {
                throw new ModelNotFoundException;
            }
            $need = $input['decision'] === 'cabut' ? RoomLoan::DISETUJUI : RoomLoan::DIAJUKAN;
            if ($loan->status !== $need) {
                return ApiResponse::error('Status pinjaman tidak memungkinkan aksi ini.', 409, 'invalid_status');
            }

            $status = ['setuju' => 'disetujui', 'tolak' => 'ditolak', 'cabut' => 'dicabut'][$input['decision']];
            $old = $loan->status;
            $loan->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $input['note'] ?? null]);

            $class = $loan->classOffering;
            $recipients = collect([$loan->requested_by]);
            if ($status === 'dicabut') {
                $recipients->push($class->lecturer_id);
            }
            $label = ['disetujui' => 'disetujui', 'ditolak' => 'ditolak', 'dicabut' => 'dicabut'][$status];
            // Jadwal ikut diperbarui: setujui memindah pertemuan yang tercakup, cabut mengembalikannya.
            $schedule = match ($status) {
                'disetujui' => RoomLoanSchedule::apply($loan, $user),
                'dicabut' => RoomLoanSchedule::revert($loan, $user),
                default => null,
            };
            $extra = match ($status) {
                'disetujui' => " {$schedule['moved']} pertemuan dipindah ke ruang ini".($schedule['skipped'] ? ", {$schedule['skipped']} dilewati (bentrok atau tidak cocok, atur manual)" : '').'.',
                'dicabut' => " {$schedule['reverted']} pertemuan dikembalikan ke ruang asal".($schedule['stuck'] ? ", {$schedule['stuck']} perlu diatur manual" : '').'.',
                default => '',
            };
            Notifier::send($recipients, 'ruang', 'Pinjam ruang '.$label, Str::limit("Pinjaman ruang {$loan->room->code} untuk {$class->course?->code} {$class->name} {$label}.{$extra}".($loan->decision_note ? " Catatan: {$loan->decision_note}" : ''), 450), '/akademik/peminjaman-ruang');
            Audit::record('room_loan.'.$status, actor: $user, request: $request, objectType: 'room_loan', objectId: $loan->id, old: ['status' => $old], new: ['status' => $status]);

            return ApiResponse::success($this->item($loan->refresh()->load(self::WITH), $user) + ['scheduleUpdate' => $schedule], 'Pinjaman ruang '.$label.'.'.$extra);
        });

        return $result;
    }

    /** Pengaju (atau Staf Akademik) membatalkan permintaan yang belum diputuskan. */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        return DB::transaction(function () use ($id, $user, $request) {
            $loan = RoomLoan::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($loan->requested_by !== $user->id && $user->role !== Role::StafAkademik) {
                throw new ModelNotFoundException;
            }
            if ($loan->status !== RoomLoan::DIAJUKAN) {
                return ApiResponse::error('Hanya permintaan yang belum diputuskan yang bisa dibatalkan.', 409, 'invalid_status');
            }
            $loan->update(['status' => 'dibatalkan']);
            Audit::record('room_loan.cancel', actor: $user, request: $request, objectType: 'room_loan', objectId: $loan->id, old: ['status' => 'diajukan'], new: ['status' => 'dibatalkan']);

            return ApiResponse::success($this->item($loan->load(self::WITH), $user), 'Permintaan dibatalkan.');
        });
    }

    /** Validasi cakupan tanggal: [dateFrom, dateTo, dates] (semua null = semua tanggal). */
    private function scope(array $input): array
    {
        $from = $input['dateFrom'] ?? null;
        $to = $input['dateTo'] ?? null;
        $dates = ! empty($input['dates']) ? collect($input['dates'])->sort()->values()->all() : null;
        $today = ClassMeeting::now()->format('Y-m-d');

        if ($dates !== null && ($from !== null || $to !== null)) {
            throw ValidationException::withMessages(['dates' => 'Pilih tanggal tertentu atau rentang tanggal, jangan keduanya.']);
        }
        if ($to !== null && $from === null) {
            throw ValidationException::withMessages(['dateFrom' => 'Isi tanggal mulai bila memilih tanggal selesai.']);
        }
        if ($from !== null && $to !== null && $to < $from) {
            throw ValidationException::withMessages(['dateTo' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
        }
        if ($from !== null && $from < $today) {
            throw ValidationException::withMessages(['dateFrom' => 'Tanggal tidak boleh di masa lalu.']);
        }
        if ($dates !== null && $dates[0] < $today) {
            throw ValidationException::withMessages(['dates' => 'Tanggal tidak boleh di masa lalu.']);
        }

        return [$from, $to === $from ? null : $to, $dates];
    }

    private function item(RoomLoan $l, User $viewer): array
    {
        $class = $l->classOffering;
        $isOwner = $viewer->role === Role::StafProdi && $viewer->study_program_id !== null && $viewer->study_program_id === $l->room->study_program_id;

        return [
            'id' => $l->id,
            'status' => $l->status,
            'reason' => $l->reason,
            'dateFrom' => $l->date_from?->format('Y-m-d'),
            'dateTo' => $l->date_to?->format('Y-m-d'),
            'dates' => $l->dates,
            'scopeLabel' => $l->scopeLabel(),
            'decisionNote' => $l->decision_note,
            'classId' => $l->class_id,
            'className' => $class->name,
            'courseCode' => $class->course?->code,
            'courseName' => $class->course?->name,
            'periodLabel' => $class->period ? "{$class->period->academic_year} {$class->period->semester}" : null,
            'classProgramCode' => $class->is_joint ? 'Gabungan' : $class->studyProgram?->code,
            'roomId' => $l->room_id,
            'roomCode' => $l->room->code,
            'roomName' => $l->room->name,
            'ownerCode' => $l->room->studyProgram?->code,
            'requestedByName' => $l->requester?->name,
            'requestedAt' => $l->created_at?->toIso8601String(),
            'decidedByName' => $l->decider?->name,
            'decidedAt' => $l->decided_at?->toIso8601String(),
            'canDecide' => $isOwner && in_array($l->status, ['diajukan', 'disetujui'], true),
            'canCancel' => $l->status === 'diajukan' && ($l->requested_by === $viewer->id || $viewer->role === Role::StafAkademik),
        ];
    }
}
