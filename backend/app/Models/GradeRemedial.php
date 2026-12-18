<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class GradeRemedial extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = ['class_id', 'student_id', 'component_id', 'original_score', 'remedial_score', 'mode', 'applied_score', 'old_final', 'new_final', 'created_by'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
