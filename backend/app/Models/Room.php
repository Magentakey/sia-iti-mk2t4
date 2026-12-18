<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    use HasUlids;

    protected $fillable = ['code', 'name', 'capacity', 'type', 'status'];

    // Sama dengan default di database, supaya respons tidak null sebelum model dimuat ulang.
    protected $attributes = ['status' => 'aktif', 'type' => 'teori'];
}
