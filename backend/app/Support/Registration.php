<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\BillingWaiver;
use App\Models\Invoice;
use App\Models\StudentStatusRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Status registrasi ulang seorang mahasiswa pada satu periode. Urutan: cuti yang disetujui, lalu tagihan terbit yang
 * lunas, lalu dispensasi. Selain itu belum terdaftar. Tidak disimpan, supaya pembayaran yang dibalik langsung terasa.
 */
class Registration
{
    public const TERDAFTAR = 'terdaftar';

    public const BELUM = 'belum';

    public const CUTI = 'cuti';

    public const STATUSES = [self::BELUM, self::TERDAFTAR, self::CUTI];

    /** @return array{status: string, reason: string} */
    public static function of(User $student, AcademicPeriod $period): array
    {
        if (self::onLeave($period)->where('student_id', $student->id)->exists()) {
            return ['status' => self::CUTI, 'reason' => 'cuti'];
        }
        $invoice = Invoice::where('student_id', $student->id)->where('period_id', $period->id)->where('status', Invoice::TERBIT)->first();
        if ($invoice !== null && BillingRules::paid($invoice->id) >= $invoice->total) {
            return ['status' => self::TERDAFTAR, 'reason' => 'lunas'];
        }
        if (BillingWaiver::where('student_id', $student->id)->where('period_id', $period->id)->exists()) {
            return ['status' => self::TERDAFTAR, 'reason' => 'dispensasi'];
        }

        return ['status' => self::BELUM, 'reason' => $invoice === null ? 'tagihan_belum_terbit' : 'tagihan_belum_lunas'];
    }

    /** Menyaring query mahasiswa menurut status, dengan aturan yang sama dengan of(). */
    public static function filter(Builder $students, AcademicPeriod $period, string $status): void
    {
        $leave = self::onLeave($period)->select('student_id');
        if ($status === self::CUTI) {
            $students->whereIn('id', $leave);

            return;
        }

        $paid = '(SELECT '.BillingRules::paidSql().' FROM payments p WHERE p.invoice_id = invoices.id)';
        $registered = fn (Builder $q) => $q
            ->whereIn('id', Invoice::query()->where('period_id', $period->id)->where('status', Invoice::TERBIT)->whereRaw("{$paid} >= invoices.total")->select('student_id'))
            ->orWhereIn('id', BillingWaiver::query()->where('period_id', $period->id)->select('student_id'));

        $students->whereNotIn('id', $leave);
        $status === self::TERDAFTAR ? $students->where($registered) : $students->whereNot($registered);
    }

    private static function onLeave(AcademicPeriod $period): Builder
    {
        return StudentStatusRequest::query()->where('period_id', $period->id)->where('type', 'cuti')->where('status', 'disetujui');
    }
}
