<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peminjaman ruang untuk kegiatan oleh mahasiswa atau dosen (bukan kelas). Disetujui staf pemilik ruang. */
class RoomRequest extends Model
{
    use HasUlids;

    public const DIAJUKAN = 'diajukan';

    public const DISETUJUI = 'disetujui';

    protected $fillable = ['room_id', 'requested_by', 'title', 'date', 'start_minute', 'end_minute', 'participants', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['date' => 'date', 'start_minute' => 'integer', 'end_minute' => 'integer', 'participants' => 'integer', 'decided_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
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
