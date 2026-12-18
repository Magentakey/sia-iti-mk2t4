<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\BillingWaiver;
use App\Models\Invoice;
use App\Models\InvoiceInstallment;
use App\Models\InvoiceItem;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Aturan tagihan yang dipakai lebih dari satu tempat. Terbayar dihitung dari pembayaran (bayar dikurangi
 * pembalikan), tidak pernah disimpan, supaya tidak ada dua sumber kebenaran.
 */
class BillingRules
{
    /** Ekspresi SQL terbayar bersih untuk sebuah tabel pembayaran (alias $alias). */
    public static function paidSql(string $alias = 'p'): string
    {
        return "COALESCE(SUM(CASE WHEN {$alias}.kind = 'bayar' THEN {$alias}.amount ELSE -{$alias}.amount END), 0)";
    }

    public static function paid(string $invoiceId): int
    {
        return (int) DB::table('payments as p')->where('p.invoice_id', $invoiceId)->selectRaw(self::paidSql().' as paid')->value('paid');
    }

    /** belum_bayar, sebagian, atau lunas. */
    public static function state(int $total, int $paid): string
    {
        if ($paid >= $total) {
            return 'lunas';
        }

        return $paid > 0 ? 'sebagian' : 'belum_bayar';
    }

    /** Tagihan terbit mahasiswa pada periode ini yang belum lunas dan tanpa dispensasi memblokir pengajuan KRS. */
    public static function blocksKrs(User $student, AcademicPeriod $period): bool
    {
        $invoice = Invoice::where('student_id', $student->id)->where('period_id', $period->id)->where('status', Invoice::TERBIT)->first();
        if ($invoice === null) {
            return false;
        }
        if (self::state($invoice->total, self::paid($invoice->id)) === 'lunas') {
            return false;
        }

        return ! BillingWaiver::where('student_id', $student->id)->where('period_id', $period->id)->exists();
    }

    public static function assertKrsAllowed(User $student, AcademicPeriod $period): void
    {
        if (self::blocksKrs($student, $period)) {
            throw new HttpResponseException(ApiResponse::error('Tagihan periode ini belum lunas. Selesaikan pembayaran atau hubungi Staf Keuangan.', 409, 'billing_unpaid'));
        }
    }

    /**
     * Cicilan dengan status: pembayaran bersih dialokasikan berurutan ke cicilan (yang lebih awal lebih dulu).
     * unpaid = bagian cicilan yang belum tertutup; state lunas, menunggu, atau terlambat (lewat jatuh tempo).
     */
    public static function installments(Invoice $invoice, int $paid, ?string $today = null): array
    {
        $today ??= now(config('academic.timezone'))->toDateString();
        $cum = 0;

        return $invoice->installments->map(function (InvoiceInstallment $c) use (&$cum, $paid, $today) {
            $cum += $c->amount;
            $unpaid = max(0, min($c->amount, $cum - $paid));
            $due = $c->due_date->toDateString();

            return [
                'id' => $c->id, 'seq' => $c->seq, 'dueDate' => $due, 'amount' => $c->amount, 'unpaid' => $unpaid,
                'state' => $unpaid === 0 ? 'lunas' : ($due < $today ? 'terlambat' : 'menunggu'),
                'feeAmount' => $c->fee_amount, 'feeAppliedAt' => $c->fee_applied_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /** Denda sekali per cicilan yang lewat jatuh tempo dan masih ada sisa. Mengembalikan daftar denda yang baru dibuat. Panggil dalam transaksi. */
    public static function applyLateFees(Invoice $invoice): array
    {
        $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
        if ($invoice->status !== Invoice::TERBIT || AcademicPeriod::whereKey($invoice->period_id)->value('status') === 'selesai') {
            return [];
        }
        $percent = (float) config('billing.late_fee_percent');
        $invoice->load('installments');
        $created = [];
        foreach (self::installments($invoice, self::paid($invoice->id)) as $row) {
            if ($row['state'] !== 'terlambat' || $row['feeAmount'] !== null) {
                continue;
            }
            $fee = max(1, (int) ceil($row['unpaid'] * $percent / 100));
            InvoiceItem::create(['invoice_id' => $invoice->id, 'name' => "Denda cicilan ke-{$row['seq']}", 'amount' => $fee]);
            InvoiceInstallment::whereKey($row['id'])->update(['fee_amount' => $fee, 'fee_applied_at' => now()]);
            $invoice->increment('total', $fee);
            $created[] = ['seq' => $row['seq'], 'amount' => $fee];
        }

        return $created;
    }
}
