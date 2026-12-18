<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentProof;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\BillingRules;
use App\Support\EvidenceFile;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bukti transfer tagihan (v1.52.0). Mahasiswa melihat rekening tujuan, mengirim bukti (pdf, jpg, png, maksimal 5 MB)
 * untuk tagihannya sendiri, dan boleh menarik bukti yang masih menunggu. Staf Keuangan memeriksa: diterima membuat
 * pembayaran (metode transfer) lewat jalur yang sama dengan pencatatan manual, ditolak wajib beralasan. Nominal dan
 * sisa tagihan tetap dihitung server dari pembayaran, bukan dari angka di bukti. Berkas tidak dibuka di peramban.
 */
class PaymentProofController extends Controller
{
    private const MAX_AMOUNT = 1_000_000_000;

    // ---- Mahasiswa ----

    public function bank(): JsonResponse
    {
        $b = config('billing.bank');

        return ApiResponse::success(['bankName' => $b['name'], 'accountNumber' => $b['account_number'], 'accountName' => $b['account_name'], 'demo' => (bool) $b['demo']]);
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $today = now(config('academic.timezone'))->toDateString();
        $input = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'transferredAt' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'senderName' => ['required', 'string', 'min:3', 'max:100'],
            'senderBank' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:300'],
            'file' => ['required', 'file', 'max:'.EvidenceFile::MAX_KB, 'mimes:'.implode(',', array_keys(EvidenceFile::TYPES)).',jpeg'],
        ]);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $ext = strtolower((string) $file->guessExtension());
        $ext = $ext === 'jpeg' ? 'jpg' : $ext;
        if (! isset(EvidenceFile::TYPES[$ext])) {
            throw ValidationException::withMessages(['file' => 'Jenis berkas tidak diterima.']);
        }
        $sender = trim($input['senderName']);
        if (mb_strlen($sender) < 3) {
            throw ValidationException::withMessages(['senderName' => 'Nama pengirim minimal 3 karakter.']);
        }

        $dir = "payment-proofs/{$request->user()->id}";
        $name = Str::ulid().'.'.$ext;
        $shown = Str::limit(trim((string) preg_replace('/[^\p{L}\p{N}\-_. ()]/u', '_', basename($file->getClientOriginalName()))), 150, '');

        $proof = DB::transaction(function () use ($request, $id, $input, $sender, $file, $dir, $name, $ext, $shown) {
            $invoice = Invoice::where('student_id', $request->user()->id)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($invoice->status !== Invoice::TERBIT) {
                return ApiResponse::error('Bukti hanya untuk tagihan yang sudah terbit.', 409, 'invalid_status');
            }
            $remaining = $invoice->total - BillingRules::paid($invoice->id);
            if ($remaining <= 0) {
                return ApiResponse::error('Tagihan ini sudah lunas.', 409, 'already_paid');
            }
            if ($input['amount'] > $remaining) {
                throw ValidationException::withMessages(['amount' => "Melebihi sisa tagihan (Rp {$remaining})."]);
            }
            if (PaymentProof::where('invoice_id', $invoice->id)->where('status', PaymentProof::MENUNGGU)->count() >= (int) config('billing.max_pending_proofs')) {
                return ApiResponse::error('Masih ada beberapa bukti yang menunggu verifikasi untuk tagihan ini.', 409, 'too_many_pending');
            }
            Storage::disk('local')->putFileAs($dir, $file, $name);
            $p = PaymentProof::create([
                'invoice_id' => $invoice->id, 'student_id' => $request->user()->id, 'amount' => $input['amount'], 'transferred_at' => $input['transferredAt'],
                'sender_name' => $sender, 'sender_bank' => isset($input['senderBank']) ? trim((string) $input['senderBank']) ?: null : null,
                'note' => isset($input['note']) ? trim((string) $input['note']) ?: null : null,
                'file_path' => "{$dir}/{$name}", 'file_name' => $shown !== '' ? $shown : "bukti.{$ext}", 'file_mime' => EvidenceFile::TYPES[$ext], 'file_size' => (int) $file->getSize(), 'status' => PaymentProof::MENUNGGU,
            ]);
            Audit::record('billing.proof.submit', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
                new: ['proofId' => $p->id, 'amount' => $p->amount, 'transferredAt' => $input['transferredAt']]);
            $rp = 'Rp'.number_format($p->amount, 0, ',', '.');
            $staff = User::where('role', Role::StafKeuangan->value)->where('status', 'aktif')->pluck('id')->all();
            Notifier::safely(fn () => Notifier::send($staff, 'tagihan', 'Bukti transfer baru', "{$request->user()->name} mengirim bukti transfer {$rp}.", '/keuangan/tagihan'));

            return $p;
        });
        if ($proof instanceof JsonResponse) {
            return $proof;
        }

        return ApiResponse::success($this->present($proof), 'Bukti terkirim, menunggu verifikasi Staf Keuangan.', 201);
    }

    /** Menarik bukti yang masih menunggu. Berkas ikut terhapus. */
    public function withdraw(Request $request, string $id): JsonResponse
    {
        $proof = PaymentProof::where('student_id', $request->user()->id)->findOrFail($id);
        if ($proof->status !== PaymentProof::MENUNGGU) {
            return ApiResponse::error('Bukti sudah diputuskan, tidak bisa ditarik.', 409, 'locked');
        }
        DB::transaction(function () use ($request, $proof) {
            Audit::record('billing.proof.withdraw', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $proof->invoice_id, old: ['proofId' => $proof->id, 'amount' => $proof->amount]);
            EvidenceFile::forget($proof->file_path);
            $proof->delete();
        });

        return ApiResponse::success(null, 'Bukti ditarik.');
    }

    public function mineFile(Request $request, string $id)
    {
        return $this->download(PaymentProof::where('student_id', $request->user()->id)->findOrFail($id));
    }

    // ---- Staf Keuangan ----

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(['status' => ['sometimes', 'in:menunggu,diterima,ditolak,semua']]);
        $status = $input['status'] ?? PaymentProof::MENUNGGU;
        $rows = PaymentProof::with(['student', 'invoice.period'])
            ->when($status !== 'semua', fn ($q) => $q->where('status', $status))
            ->orderBy('created_at')->limit(200)->get();

        return ApiResponse::success($rows->map(fn (PaymentProof $p) => $this->present($p) + [
            'invoiceId' => $p->invoice_id, 'studentName' => $p->student?->name, 'studentIdentity' => $p->student?->identity_number,
            'periodLabel' => $p->invoice?->period ? "{$p->invoice->period->academic_year} {$p->invoice->period->semester}" : null,
            'invoiceRemaining' => $p->invoice ? max(0, $p->invoice->total - BillingRules::paid($p->invoice_id)) : null,
        ])->values()->all());
    }

    public function file(string $id)
    {
        return $this->download(PaymentProof::findOrFail($id));
    }

    public function approve(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id) {
            $proof = PaymentProof::whereKey($id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::whereKey($proof->invoice_id)->lockForUpdate()->firstOrFail();
            if ($proof->status !== PaymentProof::MENUNGGU) {
                return ApiResponse::error('Bukti ini sudah diputuskan.', 409, 'already_decided');
            }
            if ($invoice->status !== Invoice::TERBIT) {
                return ApiResponse::error('Tagihan tidak lagi berstatus terbit.', 409, 'invalid_status');
            }
            $remaining = $invoice->total - BillingRules::paid($invoice->id);
            if ($proof->amount > $remaining) {
                return ApiResponse::error("Nominal bukti melebihi sisa tagihan (Rp {$remaining}). Tolak bukti ini atau minta mahasiswa mengirim ulang.", 409, 'exceeds_remaining');
            }
            $payment = Payment::create([
                'invoice_id' => $invoice->id, 'kind' => Payment::BAYAR, 'amount' => $proof->amount, 'paid_at' => $proof->transferred_at->toDateString(),
                'method' => 'transfer', 'reference' => 'TF-'.Str::upper(substr($proof->id, -10)), 'note' => Str::limit("Bukti transfer dari {$proof->sender_name}", 500, ''),
                'recorded_by' => $request->user()->id,
            ]);
            $proof->update(['status' => PaymentProof::DITERIMA, 'decided_by' => $request->user()->id, 'decided_at' => now(), 'payment_id' => $payment->id]);
            Audit::record('billing.proof.approve', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $invoice->id,
                new: ['proofId' => $proof->id, 'paymentId' => $payment->id, 'amount' => $proof->amount, 'remaining' => $remaining - $proof->amount]);
            $rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.');
            Notifier::safely(fn () => Notifier::send($invoice->student_id, 'tagihan', 'Bukti transfer diterima',
                "Pembayaran {$rp($proof->amount)} tercatat. ".($remaining - $proof->amount === 0 ? 'Tagihan lunas.' : "Sisa tagihan {$rp($remaining - $proof->amount)}."), '/tagihan'));

            return ApiResponse::success($this->present($proof->refresh()), 'Bukti diterima dan pembayaran dicatat.');
        });
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        $input = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);
        $note = trim($input['note']);
        if (mb_strlen($note) < 3) {
            throw ValidationException::withMessages(['note' => 'Alasan minimal 3 karakter.']);
        }

        return DB::transaction(function () use ($request, $id, $note) {
            $proof = PaymentProof::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($proof->status !== PaymentProof::MENUNGGU) {
                return ApiResponse::error('Bukti ini sudah diputuskan.', 409, 'already_decided');
            }
            $proof->update(['status' => PaymentProof::DITOLAK, 'decision_note' => $note, 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            Audit::record('billing.proof.reject', actor: $request->user(), request: $request, objectType: 'invoice', objectId: $proof->invoice_id,
                new: ['proofId' => $proof->id, 'amount' => $proof->amount], reason: $note);
            Notifier::safely(fn () => Notifier::send($proof->student_id, 'tagihan', 'Bukti transfer ditolak', "Alasan: {$note}. Kirim ulang bukti yang benar.", '/tagihan'));

            return ApiResponse::success($this->present($proof->refresh()), 'Bukti ditolak.');
        });
    }

    // ---- Bersama ----

    private function download(PaymentProof $p)
    {
        if (! Storage::disk('local')->exists($p->file_path)) {
            throw new ModelNotFoundException;
        }

        return Storage::disk('local')->download($p->file_path, $p->file_name, ['Content-Type' => $p->file_mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Respons tanpa path berkas. */
    public static function present(PaymentProof $p): array
    {
        return [
            'id' => $p->id, 'amount' => $p->amount, 'transferredAt' => $p->transferred_at?->toDateString(), 'senderName' => $p->sender_name,
            'senderBank' => $p->sender_bank, 'note' => $p->note, 'status' => $p->status, 'decisionNote' => $p->decision_note,
            'decidedAt' => $p->decided_at?->toIso8601String(), 'createdAt' => $p->created_at?->toIso8601String(),
            'file' => ['name' => $p->file_name, 'size' => $p->file_size, 'mime' => $p->file_mime],
        ];
    }
}
