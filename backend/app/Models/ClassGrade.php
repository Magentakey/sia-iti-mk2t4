<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassGrade extends Model
{
    use HasUlids;

    protected $guarded = [];

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
