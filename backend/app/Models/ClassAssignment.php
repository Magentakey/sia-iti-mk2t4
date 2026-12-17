<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tugas satu pertemuan. Perilaku sama dengan materi, tabelnya sendiri dan selalu bertenggat. */
class ClassAssignment extends ClassMaterial
{
    protected $table = 'class_assignments';

    protected $fillable = ['class_id', 'meeting_id', 'title', 'body', 'url', 'due_at', 'allow_late', 'weight', 'grade_component_id', 'created_by', 'file_path', 'file_name', 'file_mime', 'file_size'];

    protected function casts(): array
    {
        return parent::casts() + ['allow_late' => 'boolean', 'weight' => 'integer'];
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ClassComment::class, 'assignment_id');
    }

    public function getKindAttribute(): string
    {
        return 'tugas';
    }
}
