<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Peserta kelas dan rekap kehadiran. Pertemuan selesai tanpa catatan dihitung alpa. */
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
        $finished = $meetings->filter(fn (ClassMeeting $m) => $m->isFinished())->values();
        $records = Attendance::whereIn('meeting_id', $finished->pluck('id'))->get()->groupBy('student_id');

        $out = [];
        foreach ($studentIds as $sid) {
            $mine = ($records->get($sid) ?? collect())->keyBy('meeting_id');
            $count = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0];
            foreach ($finished as $m) {
                $count[$mine->has($m->id) ? $mine[$m->id]->status : 'alpa']++;
            }
            $total = $finished->count();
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
