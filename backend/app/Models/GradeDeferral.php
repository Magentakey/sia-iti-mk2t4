<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GradeDeferral extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $fillable = ['class_id', 'student_id', 'deadline_at', 'resolved_at', 'outcome'];

    protected function casts(): array
    {
        return ['deadline_at' => 'datetime', 'resolved_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_id');
    }
}
