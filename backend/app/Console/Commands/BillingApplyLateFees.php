<?php

namespace App\Console\Commands;

use App\Http\Controllers\BillingController;
use App\Models\Invoice;
use App\Support\BillingRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Terapkan denda pada cicilan terlambat untuk semua tagihan terbit (v1.53.0). Aman dijalankan berulang: denda sekali per cicilan. */
class BillingApplyLateFees extends Command
{
    protected $signature = 'billing:apply-late-fees';

    protected $description = 'Terapkan denda pada cicilan tagihan yang melewati jatuh tempo.';

    public function handle(): int
    {
        $done = 0;
        Invoice::where('status', Invoice::TERBIT)->whereHas('installments')->orderBy('id')->pluck('id')->each(function ($id) use (&$done) {
            DB::transaction(function () use ($id, &$done) {
                $invoice = Invoice::findOrFail($id);
                $created = BillingRules::applyLateFees($invoice);
                if ($created !== []) {
                    BillingController::auditLateFees($invoice, $created);
                    $done++;
                }
            });
        });
        $this->info("Denda diterapkan pada {$done} tagihan.");

        return self::SUCCESS;
    }
}
