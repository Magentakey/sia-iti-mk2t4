<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sesi ujian UTS atau UAS satu kelas: tanggal, jam, ruang, dan pengawas. */
class ExamSession extends Model
{
    use HasUlids;

    public const KINDS = ['uts', 'uas'];

    protected $fillable = ['class_id', 'kind', 'exam_date', 'start_minute', 'end_minute', 'room_id', 'proctor_id'];

    protected function casts(): array
    {
        return ['exam_date' => 'date', 'start_minute' => 'integer', 'end_minute' => 'integer'];
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function proctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proctor_id');
    }

    /** Bentuk respons API dan kartu ujian. */
    public function toPayload(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'date' => $this->exam_date->format('Y-m-d'),
            'startTime' => ClassSchedule::clock($this->start_minute), 'endTime' => ClassSchedule::clock($this->end_minute),
            'roomId' => $this->room_id, 'roomCode' => $this->room?->code, 'roomName' => $this->room?->name, 'roomCapacity' => $this->room?->capacity,
            'proctorId' => $this->proctor_id, 'proctorName' => $this->proctor?->name,
        ];
    }

    /** Nilai yang dibandingkan untuk mendeteksi "tidak ada perubahan". */
    public function snapshot(): array
    {
        return [
            'date' => $this->exam_date->format('Y-m-d'), 'start' => $this->start_minute, 'end' => $this->end_minute,
            'roomId' => $this->room_id, 'proctorId' => $this->proctor_id,
        ];
    }
}
