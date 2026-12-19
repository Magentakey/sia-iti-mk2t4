<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Katalog jenis kegiatan SKKM (Staf PKA). Poin = dasar jenis x pengali tingkat (config/activities.php), dibulatkan,
 * lalu dibatasi `max_points` (total per mahasiswa) bila diisi. Poin disimpan tetap saat disetujui.
 */
class SkkmKind extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_points' => 'integer', 'max_points' => 'integer', 'sort' => 'integer',
            'lecturer_required' => 'boolean', 'required' => 'boolean', 'active' => 'boolean',
        ];
    }

    /** Seluruh katalog (termasuk nonaktif, supaya data lama tetap terbaca) dengan key jenis sebagai kunci. */
    public static function catalog(): Collection
    {
        return self::query()->orderBy('sort')->orderBy('label')->get()->keyBy('key');
    }

    public static function activeKeys(): array
    {
        return self::query()->where('active', true)->pluck('key')->all();
    }

    /** Poin mentah satu kegiatan, tanpa batas total. */
    public static function rawPoints(self $kind, string $level): int
    {
        return (int) round($kind->base_points * (float) config("activities.levels.$level", 1));
    }

    /** Poin yang diberikan, setelah batas total jenis ini dikurangi poin yang sudah disetujui `$alreadyEarned`. */
    public static function pointsFor(self $kind, string $level, int $alreadyEarned = 0): int
    {
        $raw = self::rawPoints($kind, $level);

        return $kind->max_points === null ? $raw : max(0, min($raw, $kind->max_points - $alreadyEarned));
    }
}
