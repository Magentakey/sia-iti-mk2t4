<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Materi atau tugas satu kelas (teks dan tautan). Ditulis oleh Dosen pengampu. */
class ClassMaterial extends Model
{
    use HasUlids;

    public const KINDS = ['materi', 'tugas'];

    protected $fillable = ['class_id', 'meeting_id', 'kind', 'title', 'body', 'url', 'due_at', 'created_by', 'file_path', 'file_name', 'file_mime', 'file_size'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime'];
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ClassComment::class, 'material_id');
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(ClassMeeting::class, 'meeting_id');
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class, 'class_id');
    }
}
