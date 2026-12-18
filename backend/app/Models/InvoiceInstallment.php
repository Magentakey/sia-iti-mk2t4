<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class InvoiceInstallment extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['seq' => 'integer', 'amount' => 'integer', 'fee_amount' => 'integer', 'due_date' => 'date', 'fee_applied_at' => 'datetime'];
    }
}
