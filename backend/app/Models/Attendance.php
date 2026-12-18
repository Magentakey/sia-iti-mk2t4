<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use HasUlids;

    public const STATUSES = ['hadir', 'izin', 'sakit', 'alpa'];

    /** Batas minimal kehadiran untuk layak ujian (persen dari pertemuan yang sudah selesai). */
    public const MIN_PERCENT = 75;

    /** Peringatan kehadiran rendah baru dikirim setelah sekian pertemuan selesai, supaya satu alpa di awal tidak langsung memicu. */
    public const WARN_AFTER_MEETINGS = 3;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['corrected_at' => 'datetime'];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(ClassMeeting::class, 'meeting_id');
    }
}
