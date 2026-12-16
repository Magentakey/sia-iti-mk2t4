<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\LetterRequest;
use App\Models\LetterType;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\LetterRules;
use App\Support\LetterSigner;
use App\Support\Listing;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pengajuan surat: diproses, lalu selesai (bernomor, isi dibekukan) atau ditolak (alasan wajib); selesai bisa ditandai diambil.
 * Mahasiswa bisa membatalkan selama masih diproses. Staf Akademik memproses semua jenis; Staf Prodi hanya jenis yang
 * ditandai `prodi_can_process` untuk mahasiswa prodinya; Admin hanya membaca. Status, nomor, dan kelayakan hanya diputuskan
 * server; nomor dibuat berurutan per tahun di bawah kunci advisory (T-01).
 */
class LetterController extends Controller
{
    private const STATUSES = ['diproses', 'ditolak', 'selesai', 'diambil', 'dibatalkan'];

    public function mine(Request $request): JsonResponse
    {
        $student = $request->user();
        $types = LetterType::where('active', true)->orderBy('position')->orderBy('label')->get();
        $rows = LetterRequest::where('student_id', $student->id)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();
        $labels = LetterType::labels();

        return ApiResponse::success([
            'types' => $types->pluck('label', 'code')->all(),
            'typeOptions' => $types->map(fn (LetterType $t) => [
                'code' => $t->code, 'label' => $t->label,
                'needsDetails' => $t->code === LetterType::PENGANTAR_MAGANG,
                'unavailableReason' => LetterRules::ineligibleReason($student, $t->code),
            ])->values()->all(),
            'maxOpen' => (int) config('letters.max_open'),
            'items' => $rows->map(fn (LetterRequest $l) => self::item($l, false, $labels))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate(['type' => ['required', 'string', Rule::exists('letter_types', 'code')->where('active', true)]]);
        $type = (string) $request->input('type');
        $input = $request->validate([
            'purpose' => ['required', 'string', 'min:5', 'max:300'],
            'copies' => ['sometimes', 'integer', 'between:1,5'],
        ] + LetterRules::detailRules($type));
        $student = $request->user();

        $letter = DB::transaction(function () use ($request, $student, $input, $type) {
            // Kunci akun supaya dua pengajuan bersamaan tidak melewati batas.
            DB::table('users')->where('id', $student->id)->lockForUpdate()->first();
            $max = (int) config('letters.max_open');
            if (LetterRequest::where('student_id', $student->id)->where('status', 'diproses')->count() >= $max) {
                throw ValidationException::withMessages(['type' => "Masih ada {$max} pengajuan yang diproses. Tunggu salah satunya selesai atau batalkan."]);
            }
            if (($reason = LetterRules::ineligibleReason($student, $type)) !== null) {
                throw ValidationException::withMessages(['type' => $reason]);
            }
            $l = LetterRequest::create([
                'student_id' => $student->id, 'type' => $type, 'purpose' => trim($input['purpose']), 'status' => 'diproses',
                'copies' => $input['copies'] ?? 1, 'details' => LetterRules::cleanDetails($type, $input['details'] ?? []),
            ]);
            Audit::record('letter.create', actor: $student, request: $request, objectType: 'letter_request', objectId: $l->id, new: ['type' => $l->type, 'copies' => $l->copies]);

            return $l;
        });

        $labels = LetterType::labels();
        Notifier::safely(function () use ($student, $letter, $labels) {
            $recipients = Notifier::everyone([Role::StafAkademik->value]);
            if (LetterType::where('code', $letter->type)->value('prodi_can_process') && $student->study_program_id !== null) {
                $recipients = $recipients->merge(User::where('role', Role::StafProdi->value)->where('status', 'aktif')->where('study_program_id', $student->study_program_id)->pluck('id'));
            }
            Notifier::send($recipients->unique()->values(), 'surat', 'Pengajuan surat baru', "{$student->name} mengajukan ".($labels[$letter->type] ?? $letter->type).'.', '/akademik/surat');
        });

        return ApiResponse::success(self::item($letter, false, $labels), 'Pengajuan surat dikirim.', 201);
    }

    /** Mahasiswa membatalkan pengajuan miliknya selama masih diproses. */
    public function cancel(Request $request, string $id): JsonResponse
    {
        $letter = DB::transaction(function () use ($request, $id) {
            $l = LetterRequest::where('student_id', $request->user()->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($l->status !== 'diproses') {
                throw new HttpResponseException(ApiResponse::error("Pengajuan berstatus {$l->status}, tidak bisa dibatalkan.", 409, 'invalid_state'));
            }
            $l->update(['status' => 'dibatalkan']);
            Audit::record('letter.cancel', actor: $request->user(), request: $request, objectType: 'letter_request', objectId: $l->id, old: ['status' => 'diproses'], new: ['status' => 'dibatalkan']);

            return $l;
        });

        return ApiResponse::success(self::item($letter, false, LetterType::labels()), 'Pengajuan dibatalkan.');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'type' => ['sometimes', 'string', 'max:30'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'overdue' => ['sometimes', 'boolean'],
        ]);
        $query = $this->scoped($request->user())->with('student:id,name,identity_number')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->query('from'), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($request->query('to'), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->when($request->boolean('overdue'), fn ($q) => $q->where('status', 'diproses')->where('created_at', '<=', now()->subDays((int) config('letters.sla_days'))))
            ->when($request->query('q'), fn ($q, $term) => $q->whereIn('student_id', Listing::search(User::query()->select('id'), ['name', 'identity_number'], $term)));
        // Yang diproses di atas, terlama dulu (untuk SLA); sisanya terbaru dulu.
        $page = $query->orderByRaw("CASE status WHEN 'diproses' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'diproses' THEN created_at END ASC")
            ->orderByDesc('created_at')->orderByDesc('id')->paginate(Listing::perPage($request));
        $labels = LetterType::labels();

        return Listing::respond($page, fn (LetterRequest $l) => self::item($l, true, $labels));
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
            // Di luar cakupan (prodi lain, atau jenis yang bukan wewenang Staf Prodi) dijawab 404.
            $l = $this->scoped($request->user())->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($l->revoked_at !== null) {
                throw new HttpResponseException(ApiResponse::error('Surat sudah dicabut, status tidak bisa diubah.', 409, 'invalid_state'));
            }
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
                // Kelayakan dicek ulang: data akademik bisa berubah sejak diajukan.
                $student = User::findOrFail($l->student_id);
                if (($reason = LetterRules::ineligibleReason($student, $l->type)) !== null) {
                    throw new HttpResponseException(ApiResponse::error("Surat belum bisa diterbitkan: {$reason}", 409, 'not_eligible'));
                }
                $update['letter_number'] = $this->nextNumber();
                // Dibulatkan ke detik: nilai yang sama dipakai untuk tanda tangan dan akan terbaca persis dari database.
                $update['issued_at'] = now()->startOfSecond();
                $l->setRelation('student', $student);
                $update['content'] = LetterRules::build($l);
                // QR dan tanda tangan digital; tanpa kunci (di luar lokal) surat tetap terbit tanpa keduanya.
                $seal = LetterSigner::seal($update['letter_number'], $update['issued_at'], $update['content']);
                if ($seal !== null) {
                    $update += $seal;
                }
            }
            $l->update($update);
            Audit::record('letter.decide', actor: $request->user(), request: $request, objectType: 'letter_request', objectId: $l->id,
                old: ['status' => $from], new: ['status' => $to, 'letterNumber' => $l->letter_number], reason: $input['note'] ?? null);
            if ($to === 'selesai' && $l->verify_code !== null) {
                Audit::record('letter.sign', actor: $request->user(), request: $request, objectType: 'letter_request', objectId: $l->id,
                    new: ['keyId' => $l->signature_key_id, 'contentHash' => $l->content_hash]);
            }

            return $l;
        });

        $labels = LetterType::labels();
        Notifier::safely(function () use ($letter, $labels) {
            $label = $labels[$letter->type] ?? $letter->type;
            $msg = match ($letter->status) {
                'selesai' => "{$label} sudah selesai dengan nomor {$letter->letter_number}. Cetak templatnya di halaman Pengajuan surat, lalu ambil surat bertanda tangan di Biro Akademik.",
                'ditolak' => "{$label} ditolak: {$letter->note}",
                default => "{$label} sudah diambil.",
            };
            Notifier::send($letter->student_id, 'surat', 'Status pengajuan surat', $msg, '/surat');
        });

        return ApiResponse::success(self::item($letter->load('student:id,name,identity_number'), true, $labels), 'Status pengajuan diperbarui.');
    }

    /** Cabut surat yang sudah terbit (Staf Akademik, alasan wajib). Halaman verifikasi QR langsung menyatakan "dicabut" dan cetak ditutup. */
    public function revoke(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Alasan pencabutan minimal 5 karakter.']);
        }

        $letter = DB::transaction(function () use ($request, $id, $reason) {
            $l = $this->scoped($request->user())->whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($l->status, ['selesai', 'diambil'], true)) {
                throw new HttpResponseException(ApiResponse::error("Pengajuan berstatus {$l->status}, hanya surat yang sudah terbit yang bisa dicabut.", 409, 'invalid_state'));
            }
            if ($l->revoked_at !== null) {
                throw new HttpResponseException(ApiResponse::error('Surat sudah dicabut.', 409, 'invalid_state'));
            }
            $l->update(['revoked_at' => now(), 'revoked_reason' => $reason, 'revoked_by' => $request->user()->id]);
            Audit::record('letter.revoke', actor: $request->user(), request: $request, objectType: 'letter_request', objectId: $l->id,
                old: ['revoked' => false], new: ['revoked' => true, 'letterNumber' => $l->letter_number], reason: $reason);

            return $l;
        });

        $labels = LetterType::labels();
        Notifier::safely(function () use ($letter, $labels) {
            $label = $labels[$letter->type] ?? $letter->type;
            Notifier::send($letter->student_id, 'surat', 'Surat dicabut', "{$label} nomor {$letter->letter_number} dicabut dan tidak berlaku lagi. Hubungi Biro Akademik untuk keterangan.", '/surat');
        });

        return ApiResponse::success(self::item($letter->load('student:id,name,identity_number'), true, $labels), 'Surat dicabut.');
    }

    /** Templat surat untuk dicetak mahasiswa (hanya miliknya, hanya setelah selesai). */
    public function mineDocument(Request $request, string $id): JsonResponse
    {
        $l = LetterRequest::where('student_id', $request->user()->id)->whereKey($id)->firstOrFail();

        return ApiResponse::success(self::documentOf($l));
    }

    /** Templat surat untuk dicetak staf (dalam cakupannya). */
    public function document(Request $request, string $id): JsonResponse
    {
        $l = $this->scoped($request->user())->whereKey($id)->firstOrFail();

        return ApiResponse::success(self::documentOf($l));
    }

    private static function documentOf(LetterRequest $l): array
    {
        if (! in_array($l->status, ['selesai', 'diambil'], true)) {
            throw new HttpResponseException(ApiResponse::error('Surat belum diterbitkan.', 409, 'not_ready'));
        }
        if ($l->revoked_at !== null) {
            throw new HttpResponseException(ApiResponse::error('Surat sudah dicabut dan tidak bisa dicetak.', 409, 'revoked'));
        }

        return [
            'id' => $l->id, 'letterNumber' => $l->letter_number, 'status' => $l->status, 'type' => $l->type, 'copies' => $l->copies,
            'issuedAt' => $l->issued_at?->toIso8601String(), 'content' => $l->content ?? LetterRules::build($l),
            // Surat lama (sebelum v1.30.0) atau terbit tanpa kunci: null, dicetak tanpa QR.
            'verification' => $l->verify_code === null ? null : [
                'code' => $l->verify_code, 'url' => LetterSigner::verifyUrl($l->verify_code), 'signedAt' => $l->signed_at?->toIso8601String(),
            ],
        ];
    }

    /** Pengajuan yang boleh dilihat dan diproses peran ini. Staf Prodi: jenis wewenang prodi dan mahasiswa prodinya. */
    private function scoped(User $user): Builder
    {
        $query = LetterRequest::query();
        if ($user->role === Role::StafProdi) {
            $query->whereIn('type', LetterType::query()->where('prodi_can_process', true)->select('code'))
                ->whereIn('student_id', $user->study_program_id === null
                    ? User::query()->select('id')->whereRaw('1 = 0')
                    : User::query()->select('id')->where('study_program_id', $user->study_program_id));
        }

        return $query;
    }

    /** Nomor berurutan per tahun, mis. 001/SKET/ITI/12/2026. Urutan diambil dari nomor tertinggi tahun itu (bukan jumlah baris), dipanggil di dalam transaksi. */
    private function nextNumber(): string
    {
        DB::select('select pg_advisory_xact_lock(?)', [91001]);
        $year = now()->year;
        $max = (int) DB::table('letter_requests')->whereNotNull('letter_number')->where('letter_number', 'like', '%/'.$year)
            ->selectRaw("MAX(CAST(split_part(letter_number, '/', 1) AS integer)) as m")->value('m');

        return sprintf('%03d/SKET/ITI/%02d/%d', $max + 1, now()->month, $year);
    }

    /** @param array<string, string>|null $labels */
    public static function item(LetterRequest $l, bool $staff = false, ?array $labels = null): array
    {
        $labels ??= LetterType::labels();
        $row = [
            'id' => $l->id, 'type' => $l->type, 'typeLabel' => $labels[$l->type] ?? $l->type, 'purpose' => $l->purpose,
            'copies' => $l->copies, 'details' => $l->details,
            'status' => $l->status, 'letterNumber' => $l->letter_number, 'note' => $l->note,
            'createdAt' => $l->created_at?->toIso8601String(), 'decidedAt' => $l->decided_at?->toIso8601String(),
            'issuedAt' => $l->issued_at?->toIso8601String(), 'revokedAt' => $l->revoked_at?->toIso8601String(),
        ];
        if (! $staff) {
            return $row;
        }
        $waiting = $l->status === 'diproses' ? (int) $l->created_at->diffInDays(now()) : null;

        return $row + [
            'studentName' => $l->student?->name, 'studentIdentity' => $l->student?->identity_number,
            'waitingDays' => $waiting, 'overdue' => $waiting !== null && $waiting >= (int) config('letters.sla_days'),
            'revokedReason' => $l->revoked_reason, 'signed' => $l->verify_code !== null,
        ];
    }
}
