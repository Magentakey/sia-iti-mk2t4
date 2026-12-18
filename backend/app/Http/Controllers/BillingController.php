<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\BillingRate;
use App\Models\BillingWaiver;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Models\StudentStatusRequest;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\BillingRules;
use App\Support\Listing;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tagihan dan pembayaran (v1.22.0). Staf Keuangan menetapkan tarif per prodi dan periode, membuat dan menerbitkan
 * tagihan, mencatat pembayaran (manual), membalik salah catat, dan memberi dispensasi KRS. Nominal dan status bayar
 * selalu dihitung server dari pembayaran. Mahasiswa hanya melihat tagihannya sendiri; Staf Akademik dan Staf Prodi
 * hanya melihat lunas atau belum (tanpa nominal); Pimpinan hanya agregat (kelompok kecil disamarkan).
 */
class BillingController extends Controller
{
    public const MIN_GROUP = 5;

    private const METHODS = ['transfer', 'tunai', 'lainnya'];

    private const MAX_AMOUNT = 1_000_000_000;

    // ---- Tarif ----

    public function rates(Request $request): JsonResponse
    {
        $input = $request->validate([
            'periodId' => ['sometimes', 'string', 'ulid'],
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
        ]);

        $rows = BillingRate::query()
            ->when($input['periodId'] ?? null, fn ($q, $v) => $q->where('period_id', $v))
            ->when($input['studyProgramId'] ?? null, fn ($q, $v) => $q->where('study_program_id', $v))
            ->orderBy('study_program_id')->orderBy('period_id')->orderBy('name')->get();

        return ApiResponse::success($rows->map(fn (BillingRate $r) => [
            'id' => $r->id, 'studyProgramId' => $r->study_program_id, 'periodId' => $r->period_id, 'name' => $r->name, 'amount' => $r->amount,
        ])->values()->all());
    }

    /** Mengganti seluruh komponen tarif satu prodi pada satu periode. Tagihan yang sudah dibuat tidak berubah. */
    public function saveRates(Request $request): JsonResponse
    {
        $input = $request->validate([
            'studyProgramId' => ['required', 'string', 'ulid', 'exists:study_programs,id'],
            'periodId' => ['required', 'string', 'ulid', 'exists:academic_periods,id'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.name' => ['required', 'string', 'min:1', 'max:80'],
            'items.*.amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
        ]);
        $this->assertPeriodOpen($input['periodId']);

        $names = array_map(fn ($i) => mb_strtolower(trim($i['name'])), $input['items']);
        if (count(array_unique($names)) !== count($names) || in_array('', $names, true)) {
            throw ValidationException::withMessages(['items' => 'Nama komponen tidak boleh kosong atau kembar.']);
        }

        $items = DB::transaction(function () use ($request, $input) {
            BillingRate::where('study_program_id', $input['studyProgramId'])->where('period_id', $input['periodId'])->delete();
            $saved = [];
            foreach ($input['items'] as $i) {
                $saved[] = BillingRate::create([
                    'study_program_id' => $input['studyProgramId'], 'period_id' => $input['periodId'],
                    'name' => trim($i['name']), 'amount' => $i['amount'],
                ]);
            }
            Audit::record('billing.rates.save', actor: $request->user(), request: $request, objectType: 'study_program', objectId: $input['studyProgramId'],
                new: ['periodId' => $input['periodId'], 'items' => collect($saved)->map(fn ($r) => ['name' => $r->name, 'amount' => $r->amount])->all()]);

            return $saved;
        });

        return ApiResponse::success(collect($items)->map(fn (BillingRate $r) => [
            'id' => $r->id, 'studyProgramId' => $r->study_program_id, 'periodId' => $r->period_id, 'name' => $r->name, 'amount' => $r->amount,
        ])->all(), 'Tarif disimpan.');
    }

    // ---- Tagihan (Staf Keuangan) ----

    /** Membuat draf tagihan untuk mahasiswa aktif prodi yang belum punya tagihan aktif pada periode itu. */
    public function generate(Request $request): JsonResponse
    {
        $input = $request->validate([
            'studyProgramId' => ['required', 'string', 'ulid', 'exists:study_programs,id'],
            'periodId' => ['required', 'string', 'ulid', 'exists:academic_periods,id'],
        ]);
        $this->assertPeriodOpen($input['periodId']);

        $rates = BillingRate::where('study_program_id', $input['studyProgramId'])->where('period_id', $input['periodId'])->orderBy('name')->get();
        if ($rates->isEmpty()) {
            throw ValidationException::withMessages(['studyProgramId' => 'Tarif prodi ini pada periode tersebut belum ditetapkan.']);
        }
        $total = (int) $rates->sum('amount');

        $result = DB::transaction(function () use ($request, $input, $rates, $total) {
            $created = 0;
            $skipped = 0;
            // Mahasiswa yang cuti pada periode ini tidak ditagih (cuti disetujui Dekan).
            $students = User::where('role', Role::Mahasiswa->value)->where('status', 'aktif')
                ->where('study_program_id', $input['studyProgramId'])
                ->whereNotIn('id', StudentStatusRequest::where('period_id', $input['periodId'])->where('type', 'cuti')->where('status', 'disetujui')->select('student_id'))
                ->orderBy('id')->pluck('id');
            $has = Invoice::where('period_id', $input['periodId'])->where('status', '!=', Invoice::DIBATALKAN)->pluck('student_id')->flip();

            foreach ($students as $studentId) {
                if ($has->has($studentId)) {
                    $skipped++;

                    continue;
                }
                $invoice = Invoice::create(['student_id' => $studentId, 'period_id' => $input['periodId'], 'status' => Invoice::DRAF, 'total' => $total]);
                foreach ($rates as $r) {
                    InvoiceItem::create(['invoice_id' => $invoice->id, 'name' => $r->name, 'amount' => $r->amount]);
                }
                $created++;
            }
            Audit::record('billing.invoice.generate', actor: $request->user(), request: $request, objectType: 'study_program', objectId: $input['studyProgramId'],
                new: ['periodId' => $input['periodId'], 'created' => $created, 'skipped' => $skipped, 'total' => $total]);

            return ['created' => $created, 'skipped' => $skipped];
        });

        return ApiResponse::success($result, 'Draf tagihan dibuat.', 201);
    }

    /** Menerbitkan semua draf tagihan satu prodi pada satu periode. */
    public function issue(Request $request): JsonResponse
    {
        $input = $request->validate([
            'studyProgramId' => ['required', 'string', 'ulid', 'exists:study_programs,id'],
            'periodId' => ['required', 'string', 'ulid', 'exists:academic_periods,id'],
        ]);
        $this->assertPeriodOpen($input['periodId']);

        $count = DB::transaction(function () use ($request, $input) {
            $ids = Invoice::where('period_id', $input['periodId'])->where('status', Invoice::DRAF)
                ->whereIn('student_id', User::where('study_program_id', $input['studyProgramId'])->select('id'))->lockForUpdate()->pluck('id');
            Invoice::whereIn('id', $ids)->update(['status' => Invoice::TERBIT, 'issued_at' => now(), 'issued_by' => $request->user()->id]);
            Audit::record('billing.invoice.issue', actor: $request->user(), request: $request, objectType: 'study_program', objectId: $input['studyProgramId'],
                new: ['periodId' => $input['periodId'], 'issued' => $ids->count()]);

            Notifier::safely(fn () => Notifier::send(
                Invoice::whereIn('id', $ids)->pluck('student_id'), 'tagihan', 'Tagihan baru terbit',
                'Tagihan semester ini sudah terbit. Lunasi sebelum mengajukan KRS; rincian ada di menu Tagihan saya.', '/tagihan',
            ));

            return $ids->count();
        });

        return ApiResponse::success(['issued' => $count], $count > 0 ? 'Tagihan diterbitkan.' : 'Tidak ada draf untuk diterbitkan.');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'periodId' => ['sometimes', 'string', 'ulid'],
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
            'status' => ['sometimes', Rule::in([Invoice::DRAF, Invoice::TERBIT, Invoice::DIBATALKAN])],
            'paymentStatus' => ['sometimes', Rule::in(['belum_bayar', 'sebagian', 'lunas'])],
        ]);

        $paid = DB::table('payments as p')->whereColumn('p.invoice_id', 'invoices.id')->selectRaw(BillingRules::paidSql());
        $query = Invoice::query()->select('invoices.*')->addSelect(['paid' => $paid])->with(['student', 'period'])
            ->when($request->query('periodId'), fn ($q, $v) => $q->where('invoices.period_id', $v))
            ->when($request->query('studyProgramId'), fn ($q, $v) => $q->whereHas('student', fn ($s) => $s->where('study_program_id', $v)))
            ->when($request->query('status'), fn ($q, $v) => $q->where('invoices.status', $v));
        if ($state = $request->query('paymentStatus')) {
            $expr = '('.$paid->toSql().')';
            $query->where('invoices.status', Invoice::TERBIT);
            match ($state) {
                'lunas' => $query->whereRaw("{$expr} >= invoices.total"),
                'sebagian' => $query->whereRaw("{$expr} > 0 AND {$expr} < invoices.total"),
                default => $query->whereRaw("{$expr} <= 0"),
            };
        }
        if ($term = $request->query('q')) {
            $query->whereHas('student', fn ($s) => Listing::search($s, ['name', "COALESCE(identity_number, '')"], $term));
        }

        $page = $query->orderByDesc('invoices.created_at')->orderByDesc('invoices.id')->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (Invoice $i) => $this->item($i, (int) $i->paid));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $invoice = Invoice::with(['student', 'period', 'items', 'payments.recorder', 'installments'])->findOrFail($id);

        return ApiResponse::success($this->detail($invoice));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $reason = $this->reason($request);

        return DB::transaction(function () use ($request, $id, $reason) {
            $invoice = Invoice::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($invoice->status === Invoice::DIBATALKAN) {
                return ApiResponse::error('Tagihan sudah dibatalkan.', 409, 'invalid_status');
            }
            if (BillingRules::paid($invoice->id) > 0) {
                return ApiResponse::error('Tagihan sudah ada pembayarannya. Balik dulu pembayarannya.', 409, 'has_payments');
            }
            $old = ['status' => $invoice->status];
            $invoice->update(['status' => Invoice::DIBATALKAN, 'cancelled_at' => now(), 'cancelled_by' => $request->user()->id, 'cancel_reason' => $reason]);
            Audit::record('billing.invoice.cancel', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
                old: $old, new: ['status' => Invoice::DIBATALKAN, 'total' => $invoice->total], reason: $reason);

            return ApiResponse::success($this->detail($invoice->fresh(['student', 'period', 'items', 'payments.recorder'])), 'Tagihan dibatalkan.');
        });
    }

    // ---- Pembayaran ----

    public function pay(Request $request, string $id): JsonResponse
    {
        $today = now(config('academic.timezone'))->toDateString();
        $input = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'paidAt' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'method' => ['required', Rule::in(self::METHODS)],
            'reference' => ['required', 'string', 'min:3', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $reference = trim($input['reference']);
        if (mb_strlen($reference) < 3) {
            throw ValidationException::withMessages(['reference' => 'Nomor bukti minimal 3 karakter.']);
        }

        try {
            return DB::transaction(function () use ($request, $id, $input, $reference) {
                $invoice = Invoice::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($invoice->status !== Invoice::TERBIT) {
                    return ApiResponse::error('Pembayaran hanya untuk tagihan yang sudah terbit.', 409, 'invalid_status');
                }
                $remaining = $invoice->total - BillingRules::paid($invoice->id);
                if ($input['amount'] > $remaining) {
                    throw ValidationException::withMessages(['amount' => "Melebihi sisa tagihan (Rp {$remaining})."]);
                }
                $payment = Payment::create([
                    'invoice_id' => $invoice->id, 'kind' => Payment::BAYAR, 'amount' => $input['amount'], 'paid_at' => $input['paidAt'],
                    'method' => $input['method'], 'reference' => $reference, 'note' => isset($input['note']) ? trim((string) $input['note']) ?: null : null,
                    'recorded_by' => $request->user()->id,
                ]);
                Audit::record('billing.payment.record', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
                    new: ['paymentId' => $payment->id, 'amount' => $input['amount'], 'reference' => $reference, 'method' => $input['method'], 'remaining' => $remaining - $input['amount']]);

                $rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');
                Notifier::safely(fn () => Notifier::send(
                    $invoice->student_id, 'tagihan', 'Pembayaran tercatat',
                    "Pembayaran {$rp($input['amount'])} tercatat. ".($remaining - $input['amount'] === 0 ? 'Tagihan lunas.' : "Sisa tagihan {$rp($remaining - $input['amount'])}."), '/tagihan',
                ));

                return ApiResponse::success($this->detail($invoice->fresh(['student', 'period', 'items', 'payments.recorder'])), 'Pembayaran dicatat.', 201);
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Nomor bukti sudah dipakai.', 409, 'duplicate_reference');
        }
    }

    /** Membalik pembayaran yang salah catat dengan entri pembalikan; pembayaran asal tidak dihapus. */
    public function reverse(Request $request, string $id): JsonResponse
    {
        $reason = $this->reason($request);

        try {
            return DB::transaction(function () use ($request, $id, $reason) {
                $payment = Payment::whereKey($id)->lockForUpdate()->firstOrFail();
                $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->firstOrFail();
                if ($payment->kind !== Payment::BAYAR) {
                    return ApiResponse::error('Hanya pembayaran yang bisa dibalik.', 409, 'invalid_status');
                }
                if (Payment::where('reverses_id', $payment->id)->exists()) {
                    return ApiResponse::error('Pembayaran ini sudah dibalik.', 409, 'already_reversed');
                }
                $reversal = Payment::create([
                    'invoice_id' => $invoice->id, 'kind' => Payment::PEMBALIKAN, 'amount' => $payment->amount,
                    'paid_at' => now(config('academic.timezone'))->toDateString(), 'method' => $payment->method,
                    'reference' => Str::limit('BALIK-'.$payment->reference.'-'.Str::lower(Str::random(6)), 100, ''), 'note' => $reason,
                    'reverses_id' => $payment->id, 'recorded_by' => $request->user()->id,
                ]);
                Audit::record('billing.payment.reverse', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
                    new: ['paymentId' => $payment->id, 'reversalId' => $reversal->id, 'amount' => $payment->amount, 'reference' => $payment->reference], reason: $reason);

                Notifier::safely(fn () => Notifier::send(
                    $invoice->student_id, 'tagihan', 'Pembayaran dibalik',
                    'Satu pembayaran Rp'.number_format($payment->amount, 0, ',', '.')." dibalik oleh Staf Keuangan. Alasan: {$reason}.", '/tagihan',
                ));

                return ApiResponse::success($this->detail($invoice->fresh(['student', 'period', 'items', 'payments.recorder'])), 'Pembayaran dibalik.');
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Pembayaran ini sudah dibalik.', 409, 'already_reversed');
        }
    }

    // ---- Dispensasi KRS ----

    public function grantWaiver(Request $request): JsonResponse
    {
        $input = $request->validate([
            'studentId' => ['required', 'string', 'ulid'],
            'periodId' => ['required', 'string', 'ulid', 'exists:academic_periods,id'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Alasan minimal 5 karakter.']);
        }
        $student = User::where('id', $input['studentId'])->where('role', Role::Mahasiswa->value)->where('status', 'aktif')->first();
        if ($student === null) {
            throw ValidationException::withMessages(['studentId' => 'Mahasiswa aktif tidak ditemukan.']);
        }
        $this->assertPeriodOpen($input['periodId']);

        try {
            $waiver = DB::transaction(function () use ($request, $input, $reason) {
                $w = BillingWaiver::create(['student_id' => $input['studentId'], 'period_id' => $input['periodId'], 'reason' => $reason, 'granted_by' => $request->user()->id]);
                Audit::record('billing.waiver.grant', actor: $request->user(), request: $request, objectType: 'billing_waiver', objectId: $w->id,
                    new: ['studentId' => $input['studentId'], 'periodId' => $input['periodId']], reason: $reason);

                return $w;
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Mahasiswa ini sudah mendapat dispensasi pada periode tersebut.', 409, 'waiver_exists');
        }

        Notifier::safely(fn () => Notifier::send($student->id, 'tagihan', 'Dispensasi KRS diberikan', "Anda boleh mengajukan KRS walau tagihan belum lunas. Alasan: {$reason}.", '/krs'));

        return ApiResponse::success($this->waiverItem($waiver->load('student', 'granter')), 'Dispensasi diberikan.', 201);
    }

    public function revokeWaiver(Request $request, string $id): JsonResponse
    {
        DB::transaction(function () use ($request, $id) {
            $w = BillingWaiver::whereKey($id)->lockForUpdate()->firstOrFail();
            $w->delete();
            Audit::record('billing.waiver.revoke', actor: $request->user(), request: $request, objectType: 'billing_waiver', objectId: $w->id,
                old: ['studentId' => $w->student_id, 'periodId' => $w->period_id], reason: $w->reason);
        });

        return ApiResponse::success(null, 'Dispensasi dicabut.');
    }

    public function waivers(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['periodId' => ['sometimes', 'string', 'ulid']]);
        $query = BillingWaiver::with(['student', 'granter'])->when($request->query('periodId'), fn ($q, $v) => $q->where('period_id', $v))
            ->orderByDesc('created_at')->orderByDesc('id');
        $page = $query->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (BillingWaiver $w) => $this->waiverItem($w));
    }

    // ---- Mahasiswa ----

    public function mine(Request $request): JsonResponse
    {
        $request->validate(['periodId' => ['sometimes', 'string', 'ulid']]);
        $student = $request->user();

        $invoices = Invoice::with(['period', 'items', 'payments', 'proofs', 'installments'])->where('student_id', $student->id)->where('status', Invoice::TERBIT)
            ->when($request->query('periodId'), fn ($q, $v) => $q->where('period_id', $v))
            ->orderByDesc('created_at')->get();
        $waivers = BillingWaiver::where('student_id', $student->id)->pluck('period_id')->flip();

        return ApiResponse::success($invoices->map(function (Invoice $i) use ($waivers) {
            $paid = $this->netPaid($i);

            return [
                'id' => $i->id, 'periodId' => $i->period_id, 'periodLabel' => $i->period ? "{$i->period->academic_year} {$i->period->semester}" : null,
                'total' => $i->total, 'paid' => $paid, 'remaining' => max(0, $i->total - $paid), 'state' => BillingRules::state($i->total, $paid),
                'waiver' => $waivers->has($i->period_id),
                'installments' => BillingRules::installments($i, $paid),
                'items' => $i->items->sortBy('name')->values()->map(fn ($it) => ['name' => $it->name, 'amount' => $it->amount])->all(),
                'payments' => $i->payments->sortBy('created_at')->values()->map(fn (Payment $p) => [
                    'kind' => $p->kind, 'amount' => $p->amount, 'paidAt' => $p->paid_at?->toDateString(), 'method' => $p->method, 'reference' => $p->reference,
                ])->all(),
                'proofs' => $i->proofs->map(fn (PaymentProof $p) => PaymentProofController::present($p))->values()->all(),
            ];
        })->values()->all());
    }

    /**
     * QRIS demo untuk sisa tagihan sendiri. Isinya teks biasa, bukan format QRIS (EMVCo), sehingga aplikasi bank atau
     * e-wallet tidak bisa memprosesnya. Hanya membaca: pembayaran tetap dicatat Staf Keuangan.
     */
    public function qris(Request $request, string $id): JsonResponse
    {
        $invoice = Invoice::with(['period', 'payments'])->where('student_id', $request->user()->id)
            ->where('status', Invoice::TERBIT)->findOrFail($id);
        $amount = $invoice->total - $this->netPaid($invoice);
        if ($amount <= 0) {
            return ApiResponse::error('Tagihan ini sudah lunas.', 409, 'already_paid');
        }
        $reference = Str::upper(substr($invoice->id, -8));

        return ApiResponse::success([
            'demo' => true,
            'amount' => $amount,
            'reference' => $reference,
            'payload' => implode("\n", [
                'SIA ITI - QRIS DEMO',
                'BUKAN QRIS ASLI, TIDAK BISA DIBAYAR',
                "Tagihan: {$reference}",
                "Periode: {$invoice->period?->academic_year} {$invoice->period?->semester}",
                'Nominal: Rp '.number_format($amount, 0, ',', '.'),
            ]),
        ]);
    }

    // ---- Staf Akademik dan Staf Prodi: hanya lunas atau belum ----

    public function status(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + [
            'periodId' => ['sometimes', 'string', 'ulid'],
            'studyProgramId' => ['sometimes', 'string', 'ulid'],
        ]);
        $user = $request->user();

        $period = $request->query('periodId') ? AcademicPeriod::findOrFail($request->query('periodId')) : AcademicPeriod::where('status', 'aktif')->first();
        $prodiId = $request->query('studyProgramId');
        if ($user->role === Role::StafProdi) {
            if ($prodiId !== null && $prodiId !== $user->study_program_id) {
                throw new ModelNotFoundException;
            }
            $prodiId = $user->study_program_id ?? '';
        }

        $paid = DB::table('payments as p')->whereColumn('p.invoice_id', 'invoices.id')->selectRaw(BillingRules::paidSql());
        $query = Invoice::query()->select('invoices.*')->addSelect(['paid' => $paid])->with('student')
            ->where('invoices.status', Invoice::TERBIT)
            ->where('invoices.period_id', $period?->id ?? '')
            ->when($prodiId !== null, fn ($q) => $q->whereHas('student', fn ($s) => $s->where('study_program_id', $prodiId)));
        if ($term = $request->query('q')) {
            $query->whereHas('student', fn ($s) => Listing::search($s, ['name', "COALESCE(identity_number, '')"], $term));
        }
        $page = $query->orderByDesc('invoices.id')->paginate(Listing::perPage($request));
        $waivers = BillingWaiver::where('period_id', $period?->id ?? '')->pluck('student_id')->flip();

        return Listing::respond($page, fn (Invoice $i) => [
            'studentId' => $i->student_id, 'studentName' => $i->student?->name, 'studentIdentity' => $i->student?->identity_number,
            'studyProgramId' => $i->student?->study_program_id, 'periodId' => $i->period_id,
            'settled' => (int) $i->paid >= $i->total, 'waiver' => $waivers->has($i->student_id),
        ]);
    }

    // ---- Ringkasan (Staf Keuangan penuh, Pimpinan dengan penyamaran) ----

    public function summary(Request $request): JsonResponse
    {
        $input = $request->validate(['periodId' => ['nullable', 'string', 'ulid']]);
        $user = $request->user();
        $period = ! empty($input['periodId']) ? AcademicPeriod::findOrFail($input['periodId']) : AcademicPeriod::where('status', 'aktif')->first();
        $masking = $user->role === Role::Pimpinan;

        $rows = [];
        foreach (StudyProgram::orderBy('code')->get() as $p) {
            $invoices = Invoice::where('status', Invoice::TERBIT)->where('period_id', $period?->id ?? '')
                ->whereIn('student_id', User::where('study_program_id', $p->id)->select('id'))->get(['id', 'total']);
            $count = $invoices->count();
            $paidMap = DB::table('payments as p')->whereIn('p.invoice_id', $invoices->pluck('id'))->groupBy('p.invoice_id')
                ->selectRaw('p.invoice_id, '.BillingRules::paidSql().' as paid')->pluck('paid', 'invoice_id');
            $billed = (int) $invoices->sum('total');
            $paidTotal = 0;
            $settled = 0;
            foreach ($invoices as $i) {
                $pd = (int) ($paidMap[$i->id] ?? 0);
                $paidTotal += $pd;
                $settled += $pd >= $i->total ? 1 : 0;
            }
            $hide = $masking && $count < self::MIN_GROUP;
            $rows[] = [
                'studyProgramId' => $p->id, 'studyProgramCode' => $p->code, 'studyProgramName' => $p->name,
                'invoices' => $hide ? null : $count, 'billed' => $hide ? null : $billed, 'paid' => $hide ? null : $paidTotal,
                'settled' => $hide ? null : $settled, 'unsettled' => $hide ? null : $count - $settled,
                'suppressed' => $hide,
            ];
        }

        Audit::record('billing.summary.view', actor: $user, request: $request, objectType: 'academic_period', objectId: $period?->id);

        return ApiResponse::success([
            'period' => $period ? ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}", 'status' => $period->status] : null,
            'minGroup' => self::MIN_GROUP, 'programs' => $rows,
        ]);
    }

    // ---- Cicilan dan denda (v1.53.0) ----

    /** Membuat atau mengganti rencana cicilan: nominal dibagi rata (sisa rupiah ke cicilan pertama), jatuh tempo berjarak tetap. */
    public function setInstallments(Request $request, string $id): JsonResponse
    {
        $today = now(config('academic.timezone'))->toDateString();
        $input = $request->validate([
            'count' => ['required', 'integer', 'min:2', 'max:'.config('billing.max_installments')],
            'firstDueDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today],
            'intervalDays' => ['required', 'integer', 'min:7', 'max:120'],
        ]);

        return DB::transaction(function () use ($request, $id, $input) {
            $invoice = Invoice::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== Invoice::TERBIT) {
                return ApiResponse::error('Cicilan hanya untuk tagihan yang sudah terbit.', 409, 'invalid_status');
            }
            $this->assertPeriodOpen($invoice->period_id);
            if ($invoice->installments()->whereNotNull('fee_applied_at')->exists()) {
                return ApiResponse::error('Rencana cicilan tidak dapat diganti karena sudah ada denda.', 409, 'has_late_fee');
            }
            $remaining = $invoice->total - BillingRules::paid($invoice->id);
            if ($remaining < $input['count']) {
                return ApiResponse::error('Sisa tagihan terlalu kecil untuk dicicil.', 409, 'invalid_status');
            }
            $base = intdiv($remaining, $input['count']);
            $first = $remaining - $base * ($input['count'] - 1);
            $paid = BillingRules::paid($invoice->id);
            $invoice->installments()->delete();
            // Cicilan menutup total tagihan: nominal = sisa, tetapi alokasi dihitung dari total, jadi tambahkan terbayar ke cicilan pertama.
            for ($n = 1; $n <= $input['count']; $n++) {
                $invoice->installments()->create([
                    'seq' => $n, 'amount' => ($n === 1 ? $first + $paid : $base),
                    'due_date' => Carbon::parse($input['firstDueDate'])->addDays($input['intervalDays'] * ($n - 1))->toDateString(),
                ]);
            }
            Audit::record('billing.installments.set', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
                new: ['count' => $input['count'], 'firstDueDate' => $input['firstDueDate'], 'intervalDays' => $input['intervalDays'], 'remaining' => $remaining]);
            Notifier::safely(fn () => Notifier::send($invoice->student_id, 'tagihan', 'Rencana cicilan tagihan',
                "Tagihan Anda dicicil {$input['count']} kali, jatuh tempo pertama {$input['firstDueDate']}. Keterlambatan dikenai denda.", '/tagihan'));

            return ApiResponse::success($this->detail($invoice->fresh(['student', 'period', 'items', 'payments.recorder', 'installments'])), 'Rencana cicilan disimpan.', 201);
        });
    }

    public function clearInstallments(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $invoice = Invoice::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertPeriodOpen($invoice->period_id);
            if ($invoice->installments()->whereNotNull('fee_applied_at')->exists()) {
                return ApiResponse::error('Rencana cicilan tidak dapat dihapus karena sudah ada denda.', 409, 'has_late_fee');
            }
            $count = $invoice->installments()->delete();
            Audit::record('billing.installments.clear', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id, old: ['count' => $count]);

            return ApiResponse::success($this->detail($invoice->fresh(['student', 'period', 'items', 'payments.recorder', 'installments'])), 'Rencana cicilan dihapus.');
        });
    }

    /** Menerapkan denda pada cicilan yang terlambat (manual; perintah terjadwal memakai aturan yang sama). */
    public function applyLateFees(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $invoice = Invoice::findOrFail($id);
            $created = BillingRules::applyLateFees($invoice);
            if ($created === []) {
                return ApiResponse::error('Tidak ada cicilan terlambat yang belum didenda.', 409, 'no_late_installment');
            }
            self::auditLateFees($invoice, $created, $request);

            return ApiResponse::success($this->detail($invoice->fresh(['student', 'period', 'items', 'payments.recorder', 'installments'])), 'Denda diterapkan.');
        });
    }

    /** Audit dan notifikasi untuk denda baru (dipakai manual dan perintah terjadwal). */
    public static function auditLateFees(Invoice $invoice, array $created, ?Request $request = null): void
    {
        $sum = array_sum(array_column($created, 'amount'));
        Audit::record('billing.late_fee.apply', actor: $request?->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
            new: ['fees' => $created, 'sum' => $sum]);
        Notifier::safely(fn () => Notifier::send($invoice->student_id, 'tagihan', 'Denda keterlambatan cicilan',
            'Denda Rp'.number_format($sum, 0, ',', '.').' ditambahkan karena cicilan melewati jatuh tempo.', '/tagihan'));
    }

    // ---- Pembantu ----

    private function assertPeriodOpen(string $periodId): void
    {
        $period = AcademicPeriod::findOrFail($periodId);
        if ($period->status === 'selesai') {
            throw new HttpResponseException(ApiResponse::error('Periode sudah selesai, tagihannya tidak dapat diubah.', 409, 'period_closed'));
        }
    }

    private function reason(Request $request): string
    {
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 5) {
            throw ValidationException::withMessages(['reason' => 'Alasan minimal 5 karakter.']);
        }

        return $reason;
    }

    private function netPaid(Invoice $i): int
    {
        return (int) $i->payments->sum(fn (Payment $p) => $p->kind === Payment::BAYAR ? $p->amount : -$p->amount);
    }

    private function item(Invoice $i, int $paid): array
    {
        $state = $i->status === Invoice::TERBIT ? BillingRules::state($i->total, $paid) : null;

        return [
            'id' => $i->id, 'studentId' => $i->student_id, 'studentName' => $i->student?->name, 'studentIdentity' => $i->student?->identity_number,
            'studyProgramId' => $i->student?->study_program_id, 'periodId' => $i->period_id,
            'periodLabel' => $i->period ? "{$i->period->academic_year} {$i->period->semester}" : null,
            'status' => $i->status, 'total' => $i->total, 'paid' => $paid, 'remaining' => max(0, $i->total - $paid), 'state' => $state,
            'issuedAt' => $i->issued_at?->toIso8601String(),
        ];
    }

    private function detail(Invoice $i): array
    {
        $paid = $this->netPaid($i);
        $reversed = $i->payments->whereNotNull('reverses_id')->pluck('reverses_id')->flip();
        $waiver = BillingWaiver::where('student_id', $i->student_id)->where('period_id', $i->period_id)->first();

        return $this->item($i, $paid) + [
            'cancelReason' => $i->cancel_reason,
            'cancelledAt' => $i->cancelled_at?->toIso8601String(),
            'waiverId' => $waiver?->id,
            'installments' => BillingRules::installments($i, $paid),
            'items' => $i->items->sortBy('name')->values()->map(fn (InvoiceItem $it) => ['name' => $it->name, 'amount' => $it->amount])->all(),
            'payments' => $i->payments->sortBy('created_at')->values()->map(fn (Payment $p) => [
                'id' => $p->id, 'kind' => $p->kind, 'amount' => $p->amount, 'paidAt' => $p->paid_at?->toDateString(), 'method' => $p->method,
                'reference' => $p->reference, 'note' => $p->note, 'recordedByName' => $p->recorder?->name, 'createdAt' => $p->created_at?->toIso8601String(),
                'reversible' => $p->kind === Payment::BAYAR && ! $reversed->has($p->id),
            ])->all(),
        ];
    }

    private function waiverItem(BillingWaiver $w): array
    {
        return [
            'id' => $w->id, 'studentId' => $w->student_id, 'studentName' => $w->student?->name, 'studentIdentity' => $w->student?->identity_number,
            'periodId' => $w->period_id, 'reason' => $w->reason, 'grantedByName' => $w->granter?->name, 'createdAt' => $w->created_at?->toIso8601String(),
        ];
    }
}
