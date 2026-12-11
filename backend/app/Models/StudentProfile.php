<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class StudentProfile extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['nik' => 'encrypted', 'birth_date' => 'date:Y-m-d', 'validated_at' => 'datetime'];
    }
}
