<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu berkas bukti pengajuan SKKM (sertifikat, foto kegiatan, surat tugas). Maksimal 3 per pengajuan. */
class ActivityEvidence extends Model
{
    use HasUlids;

    /** Eksplisit: "evidence" tak terhitung di pluralizer Laravel, nama bawaan jadi activity_evidence. */
    protected $table = 'activity_evidences';

    protected $guarded = [];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(StudentActivity::class, 'activity_id');
    }
}
