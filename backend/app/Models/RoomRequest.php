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

    protected $fillable = ['room_id', 'requested_by', 'meeting_id', 'title', 'date', 'start_minute', 'end_minute', 'participants', 'reason', 'status', 'decided_by', 'decided_at', 'decision_note'];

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

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(ClassMeeting::class, 'meeting_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Apakah dosen pengampu kelas sudah mendapat persetujuan memakai ruang ini pada tanggal dan jam itu lewat pengajuan
     * ruang (membuka ketidakcocokan pemilik ruang untuk satu pertemuan).
     */
    public static function grants(ClassOffering $class, Room $room, string $date, int $start, int $end): bool
    {
        // Pengajuan dosen pengampu, atau pengajuan staf yang tertaut ke pertemuan kelas ini.
        return self::where('status', self::DISETUJUI)->where('room_id', $room->id)
            ->where(fn ($q) => $q->where('requested_by', $class->lecturer_id)->orWhereIn('meeting_id', ClassMeeting::where('class_id', $class->id)->select('id')))
            ->whereDate('date', $date)->where('start_minute', '<=', $start)->where('end_minute', '>=', $end)->exists();
    }
}
