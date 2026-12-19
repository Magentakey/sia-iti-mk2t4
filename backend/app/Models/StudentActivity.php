<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentActivity extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['activity_date' => 'date:Y-m-d', 'decided_at' => 'datetime', 'lecturer_decided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function evidences(): HasMany
    {
        return $this->hasMany(ActivityEvidence::class, 'activity_id')->orderBy('created_at')->orderBy('id');
    }

    public function lecturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lecturer_id');
    }
}
