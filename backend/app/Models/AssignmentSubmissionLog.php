<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Catatan teks tiap kiriman tugas. Hanya ditambah, tidak pernah diubah. */
class AssignmentSubmissionLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['assignment_id', 'student_id', 'action', 'late', 'entry'];

    protected function casts(): array
    {
        return ['late' => 'boolean', 'created_at' => 'datetime'];
    }
}
