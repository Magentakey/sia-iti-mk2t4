<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Krs extends Model
{
    use HasUlids;

    public const DRAF = 'draf';

    public const DIAJUKAN = 'diajukan';

    public const DISETUJUI_PA = 'disetujui_pa';

    public const DISETUJUI = 'disetujui';

    public const DITOLAK = 'ditolak';

    public const STATUSES = [self::DRAF, self::DIAJUKAN, self::DISETUJUI_PA, self::DISETUJUI, self::DITOLAK];

    /** Status yang menahan kursi kelas. */
    public const HOLDING = [self::DIAJUKAN, self::DISETUJUI_PA, self::DISETUJUI];

    protected $table = 'krs';

    // Tidak ada $fillable: KRS hanya dibuat dan diubah lewat kode server, tidak dari request (E-02).
    protected $guarded = [];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'pa_decided_at' => 'datetime', 'head_decided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'period_id');
    }

    public function paDecider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pa_decided_by');
    }

    public function headDecider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_decided_by');
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(ClassOffering::class, 'krs_items', 'krs_id', 'class_id');
    }
}
