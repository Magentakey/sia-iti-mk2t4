<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Room extends Model
{
    use HasUlids;

    protected $fillable = ['code', 'name', 'capacity', 'type', 'study_program_id', 'status'];

    // Sama dengan default di database, supaya respons tidak null sebelum model dimuat ulang.
    protected $attributes = ['status' => 'aktif', 'type' => 'teori'];

    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }
}
