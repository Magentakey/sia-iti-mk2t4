<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\Krs;
use App\Models\StudentStatusRequest;
use App\Models\User;
use App\Support\AcademicRelations;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\InactiveStudentKrs;
use App\Support\KrsCancellation;
use App\Support\Listing;
use App\Support\Notifier;
use App\Support\Sessions;
use App\Support\StudentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Status semester: cuti atau berhenti studi. Alur dua tahap yang ditentukan server: Dosen PA mahasiswa memutuskan
 * pengajuan yang diajukan, lalu Dekan memutuskan yang sudah disetujui dosen. Cuti yang disetujui menutup KRS dan
 * penerbitan tagihan periode itu; berhenti studi menonaktifkan akun dan mengakhiri Dosen PA (BR, T-01, E-01, R-02).
 */
class StatusRequestController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $me = $request->user();
        $period = AcademicPeriod::where('status', 'aktif')->first();
        $rows = StudentStatusRequest::with('period')->where('student_id', $me->id)->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();

        return ApiResponse::success([
            'period' => $period ? ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"] : null,
            'onLeave' => $period !== null && StudentStatus::onLeave($me, $period),
            'leaveUsed' => StudentStatus::leaveCount($me->id), 'leaveMax' => StudentStatusRequest::MAX_LEAVE,
            'open' => $rows->contains(fn ($r) => in_array($r->status, StudentStatusRequest::OPEN, true)),
            'items' => $rows->map(fn ($r) => self::item($r))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $me = $request->user();
        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys(StudentStatusRequest::TYPES))],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::error('Belum ada periode akademik aktif.', 409, 'no_active_period');
        }
        $advisorId = AcademicRelations::advisorIdOf($me->id);
        if ($advisorId === null) {
            return ApiResponse::error('Anda belum memiliki Dosen PA. Hubungi Staf Prodi.', 409, 'no_advisor');
        }

        try {
            $r = DB::transaction(function () use ($request, $me, $input, $period) {
                DB::table('users')->where('id', $me->id)->lockForUpdate()->first();
                if (StudentStatusRequest::where('student_id', $me->id)->whereIn('status', StudentStatusRequest::OPEN)->exists()) {
                    throw new HttpResponseException(ApiResponse::error('Masih ada pengajuan status semester yang berjalan.', 409, 'open_request'));
                }
                if ($input['type'] === 'cuti') {
                    if (StudentStatus::leaveCount($me->id) >= StudentStatusRequest::MAX_LEAVE) {
                        throw ValidationException::withMessages(['type' => 'Batas cuti akademik '.StudentStatusRequest::MAX_LEAVE.' semester sudah terpakai.']);
                    }
                }
                $r = StudentStatusRequest::create($input + ['student_id' => $me->id, 'period_id' => $period->id, 'status' => 'diajukan']);
                Audit::record('status_request.create', actor: $me, request: $request, objectType: 'status_request', objectId: $r->id, new: ['type' => $r->type, 'periodId' => $period->id]);

                return $r;
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Masih ada pengajuan status semester yang berjalan.', 409, 'open_request');
        }

        Notifier::safely(fn () => Notifier::send($advisorId, 'status', 'Pengajuan status semester menunggu Anda', "{$me->name} mengajukan ".StudentStatusRequest::TYPES[$r->type].'.', '/akademik/status-semester'));

        return ApiResponse::success(self::item($r->load('period')), 'Pengajuan dikirim ke Dosen PA.', 201);
    }

    public function cancel(Request $request): JsonResponse
    {
        $me = $request->user();
        $r = DB::transaction(function () use ($request, $me) {
            $r = StudentStatusRequest::where('student_id', $me->id)->whereIn('status', StudentStatusRequest::OPEN)->lockForUpdate()->first();
            if ($r === null) {
                throw new ModelNotFoundException;
            }
            $from = $r->status;
            $r->update(['status' => 'dibatalkan']);
            Audit::record('status_request.cancel', actor: $me, request: $request, objectType: 'status_request', objectId: $r->id, old: ['status' => $from], new: ['status' => 'dibatalkan']);

            return $r;
        });

        return ApiResponse::success(self::item($r->load('period')), 'Pengajuan dibatalkan.');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(['diajukan', 'disetujui_dosen', 'disetujui', 'ditolak', 'dibatalkan'])],
            'needsAction' => ['sometimes', 'boolean'],
        ]);
        $user = $request->user();
        $query = $this->scoped($user)->with(['student:id,name,identity_number,study_program_id', 'period']);
        $query->when($request->query('status'), fn ($q, $s) => $q->where('status', $s));
        if ($request->boolean('needsAction')) {
            $query->where('status', $user->role === Role::Dekan ? 'disetujui_dosen' : 'diajukan');
        }
        $page = $query->orderByRaw("CASE status WHEN 'diajukan' THEN 0 WHEN 'disetujui_dosen' THEN 1 ELSE 2 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn ($r) => self::item($r, true));
    }

    /** Tahap 1: Dosen PA mahasiswa itu. */
    public function paDecision(Request $request, string $id): JsonResponse
    {
        return $this->decide($request, $id, 'diajukan', 'disetujui_dosen', 'pa');
    }

    /** Tahap 2: Dekan. */
    public function deanDecision(Request $request, string $id): JsonResponse
    {
        return $this->decide($request, $id, 'disetujui_dosen', 'disetujui', 'dean');
    }

    private function decide(Request $request, string $id, string $needs, string $approvedStatus, string $stage): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate(['decision' => ['required', Rule::in(['setuju', 'tolak'])], 'note' => ['nullable', 'string', 'max:500']]);
        if ($input['decision'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        $krsCancelled = false;
        $r = DB::transaction(function () use ($request, $user, $id, $input, $needs, $approvedStatus, $stage, &$krsCancelled) {
            $r = StudentStatusRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($stage === 'pa' && ! AcademicRelations::isAdvisorOf($user, $r->student_id)) {
                throw new ModelNotFoundException;   // bukan Dosen PA mahasiswa ini
            }
            if ($r->status !== $needs) {
                throw new HttpResponseException(ApiResponse::error("Pengajuan berstatus {$r->status}, bukan menunggu keputusan tahap ini.", 409, 'invalid_state'));
            }

            $to = $input['decision'] === 'setuju' ? $approvedStatus : 'ditolak';
            $r->update(["{$stage}_decided_by" => $user->id, "{$stage}_decided_at" => now(), "{$stage}_note" => $input['note'] ?? null, 'status' => $to]);

            if ($to === 'disetujui' && $r->type === 'berhenti_studi') {
                $this->applyResignation($r);
            }
            if ($to === 'disetujui' && $r->type === 'cuti') {
                $krsCancelled = $this->applyLeave($r);
            }
            Audit::record("status_request.{$stage}_decision", actor: $user, request: $request, objectType: 'status_request', objectId: $r->id,
                old: ['status' => $needs], new: ['status' => $to, 'type' => $r->type], reason: $input['note'] ?? null);

            return $r;
        });

        Notifier::safely(function () use ($r, $stage, $krsCancelled) {
            $label = StudentStatusRequest::TYPES[$r->type];
            $msg = match ($r->status) {
                'disetujui_dosen' => "{$label} disetujui Dosen PA dan menunggu Dekan.",
                'disetujui' => "{$label} disetujui.".($krsCancelled ? ' KRS Anda pada semester ini ikut dibatalkan.' : ''),
                default => "{$label} ditolak: ".($stage === 'pa' ? $r->pa_note : $r->dean_note),
            };
            Notifier::send($r->student_id, 'status', 'Status pengajuan semester', $msg, '/status-semester');
            if ($r->status === 'disetujui_dosen') {
                Notifier::send(Notifier::everyone([Role::Dekan->value]), 'status', 'Pengajuan status semester menunggu Dekan', "{$r->student?->name} mengajukan {$label}.", '/akademik/status-semester');
            }
        });

        return ApiResponse::success(self::item($r->load(['student:id,name,identity_number', 'period']), true), 'Keputusan tersimpan.');
    }

    /** Cuti yang disetujui Dekan: KRS periode itu yang sudah diajukan atau disetujui dibatalkan otomatis. */
    private function applyLeave(StudentStatusRequest $r): bool
    {
        $krs = Krs::where('student_id', $r->student_id)->where('period_id', $r->period_id)->whereIn('status', Krs::HOLDING)->lockForUpdate()->first();
        if ($krs !== null) {
            KrsCancellation::cancel($krs, request()->user(), request(), 'Cuti akademik disetujui');
        }

        return $krs !== null;
    }

    /** Berhenti studi yang disetujui Dekan: akun dinonaktifkan, Dosen PA diakhiri, semua sesi dicabut. */
    private function applyResignation(StudentStatusRequest $r): void
    {
        $student = User::whereKey($r->student_id)->lockForUpdate()->firstOrFail();
        $student->forceFill(['status' => 'nonaktif'])->save();
        AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->update(['ended_at' => now()]);
        InactiveStudentKrs::withdrawFor($student, request()->user(), request());
        Sessions::revokeAll($student);
    }

    private function scoped(User $user): Builder
    {
        $q = StudentStatusRequest::query();

        return match ($user->role) {
            Role::Dosen => $q->whereIn('student_id', AdvisorAssignment::where('lecturer_id', $user->id)->whereNull('ended_at')->select('student_id')),
            Role::StafProdi => $user->study_program_id === null ? $q->whereRaw('1 = 0') : $q->whereIn('student_id', User::query()->select('id')->where('study_program_id', $user->study_program_id)),
            default => $q,
        };
    }

    public static function item(StudentStatusRequest $r, bool $staff = false): array
    {
        $row = [
            'id' => $r->id, 'type' => $r->type, 'typeLabel' => StudentStatusRequest::TYPES[$r->type] ?? $r->type, 'reason' => $r->reason, 'status' => $r->status,
            'period' => $r->period ? "{$r->period->academic_year} {$r->period->semester}" : null,
            'paNote' => $r->pa_note, 'paDecidedAt' => $r->pa_decided_at?->toIso8601String(),
            'deanNote' => $r->dean_note, 'deanDecidedAt' => $r->dean_decided_at?->toIso8601String(), 'createdAt' => $r->created_at?->toIso8601String(),
        ];

        return $staff ? $row + ['studentId' => $r->student_id, 'studentName' => $r->student?->name, 'studentIdentity' => $r->student?->identity_number] : $row;
    }
}
