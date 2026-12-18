<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class RoomLoan extends Model
{
    use HasUlids;

    public const DIAJUKAN = 'diajukan';

    public const DISETUJUI = 'disetujui';

    protected $fillable = ['room_id', 'class_id', 'requested_by', 'status', 'reason', 'decided_by', 'decided_at', 'decision_note', 'date_from', 'date_to', 'dates', 'applied'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'date_from' => 'date', 'date_to' => 'date', 'dates' => 'array', 'applied' => 'array'];
    }

    /** Tanpa batas tanggal: berlaku untuk semua tanggal, jadwal mingguan, dan ujian. */
    public function isAll(): bool
    {
        return $this->dates === null && $this->date_from === null;
    }

    /** Apakah pinjaman ini membuka ruang pada tanggal $date (Y-m-d). */
    public function coversDate(string $date): bool
    {
        if ($this->dates !== null) {
            return in_array($date, $this->dates, true);
        }
        if ($this->date_from === null) {
            return true;
        }
        $from = $this->date_from->format('Y-m-d');
        $to = $this->date_to?->format('Y-m-d') ?? $from;

        return $date >= $from && $date <= $to;
    }

    /** Apakah dua pinjaman memuat paling sedikit satu tanggal yang sama. */
    public function overlaps(self $other): bool
    {
        if ($this->isAll() || $other->isAll()) {
            return true;
        }
        if ($this->dates !== null) {
            return collect($this->dates)->contains(fn ($d) => $other->coversDate($d));
        }
        if ($other->dates !== null) {
            return collect($other->dates)->contains(fn ($d) => $this->coversDate($d));
        }

        return $this->coversDate($other->date_from->format('Y-m-d')) || $other->coversDate($this->date_from->format('Y-m-d'));
    }

    public function scopeLabel(): string
    {
        $f = fn (string $d) => Carbon::parse($d)->format('d/m/Y');
        if ($this->dates !== null) {
            return 'tanggal '.collect($this->dates)->map($f)->implode(', ');
        }
        if ($this->date_from === null) {
            return 'semua tanggal';
        }
        $from = $f($this->date_from->format('Y-m-d'));

        return $this->date_to === null ? "tanggal {$from}" : "tanggal {$from} s.d. ".$f($this->date_to->format('Y-m-d'));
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
