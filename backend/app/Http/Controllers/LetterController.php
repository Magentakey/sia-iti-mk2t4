<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\LetterRequest;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use App\Support\Notifier;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan surat: diproses, lalu selesai (bernomor) atau ditolak (alasan wajib); selesai bisa ditandai diambil.
 * Status dan nomor hanya diubah server; nomor dibuat berurutan per tahun di bawah kunci advisory (T-01).
 */
class LetterController extends Controller
{
    private const MAX_OPEN = 3;

    public function mine(Request $request): JsonResponse
    {
        $rows = LetterRequest::where('student_id', $request->user()->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return ApiResponse::success([
            'types' => LetterRequest::TYPES,
            'items' => $rows->map(fn (LetterRequest $l) => self::item($l))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', Rule::in(array_keys(LetterRequest::TYPES))],
            'purpose' => ['required', 'string', 'min:5', 'max:300'],
        ]);
        $student = $request->user();

        $letter = DB::transaction(function () use ($request, $student, $input) {
            // Kunci akun supaya dua pengajuan bersamaan tidak melewati batas.
            DB::table('users')->where('id', $student->id)->lockForUpdate()->first();
            if (LetterRequest::where('student_id', $student->id)->where('status', 'diproses')->count() >= self::MAX_OPEN) {
                throw ValidationException::withMessages(['type' => 'Masih ada '.self::MAX_OPEN.' pengajuan yang diproses. Tunggu salah satunya selesai.']);
            }
            $l = LetterRequest::create($input + ['student_id' => $student->id, 'status' => 'diproses']);
            Audit::record('letter.create', actor: $student, request: $request, objectType: 'letter_request', objectId: $l->id, new: ['type' => $l->type]);

            return $l;
        });

        Notifier::safely(fn () => Notifier::send(Notifier::everyone([Role::StafAkademik->value]), 'surat', 'Pengajuan surat baru', "{$student->name} mengajukan ".LetterRequest::TYPES[$letter->type].'.', '/akademik/surat'));

        return ApiResponse::success(self::item($letter), 'Pengajuan surat dikirim.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(['diproses', 'ditolak', 'selesai', 'diambil'])]]);
        $query = LetterRequest::with('student:id,name,identity_number')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $term) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $term)));
        $page = $query->orderByRaw("CASE status WHEN 'diproses' THEN 0 ELSE 1 END")->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (LetterRequest $l) => self::item($l, true));
    }

    public function decision(Request $request, string $id): JsonResponse
    {
        $input = $request->validate([
            'action' => ['required', Rule::in(['selesai', 'tolak', 'diambil'])],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        if ($input['action'] === 'tolak' && trim((string) ($input['note'] ?? '')) === '') {
            throw ValidationException::withMessages(['note' => 'Alasan penolakan wajib diisi.']);
        }

        $letter = DB::transaction(function () use ($request, $id, $input) {
            $l = LetterRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            $from = $l->status;
            $to = ['selesai' => 'selesai', 'tolak' => 'ditolak', 'diambil' => 'diambil'][$input['action']];
            $allowed = ['diproses' => ['selesai', 'ditolak'], 'selesai' => ['diambil']][$from] ?? [];
            if (! in_array($to, $allowed, true)) {
                throw new HttpResponseException(ApiResponse::error("Pengajuan berstatus {$from} tidak bisa diubah menjadi {$to}.", 409, 'invalid_state'));
            }

            $update = ['status' => $to, 'decided_by' => $request->user()->id, 'decided_at' => now()];
            if (array_key_exists('note', $input)) {
                $update['note'] = $input['note'];
            }
            if ($to === 'selesai') {
                $update['letter_number'] = $this->nextNumber();
            }
            $l->update($update);
            Audit::record('letter.decide', actor: $request->user(), request: $request, objectType: 'letter_request', objectId: $l->id,
                old: ['status' => $from], new: ['status' => $to, 'letterNumber' => $l->letter_number], reason: $input['note'] ?? null);

            return $l;
        });

        Notifier::safely(function () use ($letter) {
            $label = LetterRequest::TYPES[$letter->type];
            $msg = match ($letter->status) {
                'selesai' => "{$label} sudah selesai dengan nomor {$letter->letter_number}. Silakan diambil.",
                'ditolak' => "{$label} ditolak: {$letter->note}",
                default => "{$label} sudah diambil.",
            };
            Notifier::send($letter->student_id, 'surat', 'Status pengajuan surat', $msg, '/surat');
        });

        return ApiResponse::success(self::item($letter->load('student:id,name,identity_number'), true), 'Status pengajuan diperbarui.');
    }

    /** Nomor berurutan per tahun, mis. 001/SKET/ITI/12/2026. Dipanggil di dalam transaksi. */
    private function nextNumber(): string
    {
        DB::select('select pg_advisory_xact_lock(?)', [91001]);
        $year = now()->year;
        $seq = LetterRequest::whereNotNull('letter_number')->whereYear('decided_at', $year)->count() + 1;

        return sprintf('%03d/SKET/ITI/%02d/%d', $seq, now()->month, $year);
    }

    public static function item(LetterRequest $l, bool $staff = false): array
    {
        $row = [
            'id' => $l->id, 'type' => $l->type, 'typeLabel' => LetterRequest::TYPES[$l->type] ?? $l->type, 'purpose' => $l->purpose,
            'status' => $l->status, 'letterNumber' => $l->letter_number, 'note' => $l->note,
            'createdAt' => $l->created_at?->toIso8601String(), 'decidedAt' => $l->decided_at?->toIso8601String(),
        ];

        return $staff ? $row + ['studentName' => $l->student?->name, 'studentIdentity' => $l->student?->identity_number] : $row;
    }
}
