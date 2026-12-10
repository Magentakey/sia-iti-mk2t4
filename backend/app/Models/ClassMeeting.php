<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassMeeting extends Model
{
    use HasUlids;

    public const MAX_PER_CLASS = 16;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meeting_date' => 'date:Y-m-d', 'closed_at' => 'datetime', 'is_extra' => 'boolean'];
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'meeting_id');
    }

    public static function tz(): string
    {
        return config('academic.timezone');
    }

    /** Sekarang menurut jam server pada zona kampus. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->meeting_date->format('Y-m-d'), self::tz())->startOfDay()->addMinutes($this->start_minute);
    }

    public function endsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->meeting_date->format('Y-m-d'), self::tz())->startOfDay()->addMinutes($this->end_minute);
    }

    /** Presensi terkunci begitu jam selesai lewat (jam server). Sesudah itu hanya lewat koreksi Staf Akademik. */
    public function isLocked(): bool
    {
        return self::now()->greaterThanOrEqualTo($this->endsAt());
    }

    /** dijadwalkan (belum mulai), terbuka (dosen mengisi), ditutup (belum lewat jam, masih bisa dibuka lagi), terkunci (jam lewat). */
    public function state(): string
    {
        if ($this->isLocked()) {
            return 'terkunci';
        }
        if ($this->closed_at === null && self::now()->lessThan($this->startsAt())) {
            return 'dijadwalkan';
        }

        return $this->closed_at !== null ? 'ditutup' : 'terbuka';
    }

    /** Pertemuan yang sudah selesai dihitung di rekap: ditutup dosen atau jamnya lewat. */
    public function isFinished(): bool
    {
        return $this->closed_at !== null || $this->isLocked();
    }
}
