<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\BillingWaiver;
use App\Models\Invoice;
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
}
