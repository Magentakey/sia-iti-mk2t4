<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Peserta kelas dan rekap kehadiran. Pertemuan selesai tanpa catatan dihitung alpa. Catatan yang sudah disimpan dosen
 * langsung dihitung untuk mahasiswa itu, walau pertemuannya belum ditutup.
 */
class AttendanceStats
{
    /** Id mahasiswa peserta: KRS disetujui penuh yang memuat kelas ini. */
    public static function participantIds(ClassOffering|string $class): Collection
    {
        $id = $class instanceof ClassOffering ? $class->id : $class;

        return DB::table('krs_items')
            ->join('krs', 'krs.id', '=', 'krs_items.krs_id')
            ->where('krs_items.class_id', $id)
            ->where('krs.status', 'disetujui')
            ->pluck('krs.student_id');
    }

    /**
     * @param  Collection  $meetings  pertemuan kelas (model)
     * @return array<string, array{hadir:int,izin:int,sakit:int,alpa:int,total:int,percent:?float,eligible:?bool}>
     */
    public static function summarize(Collection $meetings, iterable $studentIds): array
    {
        $live = $meetings->filter(fn (ClassMeeting $m) => $m->cancelled_at === null)->values();
        $records = Attendance::whereIn('meeting_id', $live->pluck('id'))->get()->groupBy('student_id');

        $out = [];
        foreach ($studentIds as $sid) {
            $mine = ($records->get($sid) ?? collect())->keyBy('meeting_id');
            $count = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0];
            foreach ($live as $m) {
                if ($mine->has($m->id)) {
                    $count[$mine[$m->id]->status]++;
                } elseif ($m->isFinished()) {
                    $count['alpa']++;
                }
            }
            $total = array_sum($count);
            $percent = $total === 0 ? null : round($count['hadir'] / $total * 100, 1);
            $out[$sid] = $count + [
                'total' => $total,
                'percent' => $percent,
                'eligible' => $percent === null ? null : $percent >= Attendance::MIN_PERCENT,
            ];
        }

        return $out;
    }
}
