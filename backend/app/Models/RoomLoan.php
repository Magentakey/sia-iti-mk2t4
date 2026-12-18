<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomLoan extends Model
{
    use HasUlids;

    public const DIAJUKAN = 'diajukan';

    public const DISETUJUI = 'disetujui';

    protected $fillable = ['room_id', 'class_id', 'requested_by', 'status', 'reason', 'decided_by', 'decided_at', 'decision_note', 'meetings'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'meetings' => 'array'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
