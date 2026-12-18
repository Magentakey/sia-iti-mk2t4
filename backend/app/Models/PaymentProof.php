<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bukti transfer yang dikirim Mahasiswa untuk satu tagihan, menunggu verifikasi Staf Keuangan. */
class PaymentProof extends Model
{
    use HasUlids;

    public const MENUNGGU = 'menunggu';

    public const DITERIMA = 'diterima';

    public const DITOLAK = 'ditolak';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'transferred_at' => 'date', 'decided_at' => 'datetime', 'file_size' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
