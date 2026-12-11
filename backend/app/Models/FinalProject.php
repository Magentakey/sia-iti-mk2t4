<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class FinalProject extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['defense_at' => 'datetime', 'decided_at' => 'datetime', 'final_score' => 'float'];
    }
}
