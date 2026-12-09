<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyProgram extends Model
{
    use HasUlids;

    // head_id sengaja tidak fillable: Kaprodi hanya ditetapkan lewat endpoint khusus (E-02, BR-16).
    protected $fillable = ['code', 'name'];

    public function head(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_id');
    }
}
