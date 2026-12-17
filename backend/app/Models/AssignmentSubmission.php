<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pengumpulan satu Mahasiswa untuk satu tugas, beserta nilai dan feedback Dosen. */
class AssignmentSubmission extends Model
{
    use HasUlids;

    protected $fillable = ['assignment_id', 'student_id', 'body', 'body_format', 'file_path', 'file_name', 'file_size', 'submitted_at', 'score', 'feedback', 'graded_at'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'graded_at' => 'datetime', 'score' => 'integer'];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ClassAssignment::class, 'assignment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
