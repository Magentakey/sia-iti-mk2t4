<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ClassSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Membuat dan menyelaraskan pertemuan 1 sampai 16 dari slot mingguan. Jadwal mingguan hanya patokan awal: pertemuan
 * yang sudah dipindah, dibatalkan, diisi, atau sudah mulai tidak pernah disentuh. Aman dipanggil berulang.
 */
class MeetingPlanner
{
    public const UTS_NUMBER = 8;

    public const UAS_NUMBER = 16;

    /** @return int jumlah pertemuan yang dibuat atau diubah (dry run: yang akan dibuat atau diubah) */
    public static function sync(ClassOffering|string $class, bool $dryRun = false): int
    {
        $id = $class instanceof ClassOffering ? $class->id : $class;

        return DB::transaction(function () use ($id, $dryRun) {
            $class = ClassOffering::with('period')->whereKey($id)->lockForUpdate()->first();
            $period = $class?->period;
            if ($period === null || $period->status === 'selesai' || $period->class_start_at === null || $period->class_end_at === null) {
                return 0;
            }

            $now = ClassMeeting::now();
            $all = ClassMeeting::where('class_id', $id)->orderBy('number')->get();
            $filled = Attendance::whereIn('meeting_id', $all->pluck('id'))->pluck('meeting_id')->flip();
            $pristine = fn (ClassMeeting $m) => $m->is_planned && $m->opened_at === null && $m->closed_at === null
                && $m->cancelled_at === null && $m->original_date === null && ! $filled->has($m->id) && $m->startsAt()->greaterThan($now);

            $kept = $all->reject($pristine);
            $replaceable = $all->filter($pristine)->toBase()->keyBy('number');   // toBase: only() milik Eloquent memakai id
            $taken = $kept->mapWithKeys(fn (ClassMeeting $m) => [$m->meeting_date->format('Y-m-d').'|'.$m->start_minute => true]);
            $slots = ClassSchedule::where('class_id', $id)->get();
            $occurrences = LearningSchedule::occurrences($period, $slots);
            $initial = ! $all->contains('is_planned', true);

            $desired = [];
            $cursor = null;
            $i = 0;
            for ($number = 1; $number <= ClassMeeting::MAX_PER_CLASS; $number++) {
                if ($m = $kept->firstWhere('number', $number)) {
                    // Pertemuan yang dipindah memakai tanggal asalnya sebagai patokan, supaya yang lain tidak bergeser.
                    $anchor = $m->original_date === null ? $m->startsAt() : self::at($m->original_date->format('Y-m-d'), $m->original_start_minute);
                    $cursor = $cursor === null || $anchor->greaterThan($cursor) ? $anchor : $cursor;

                    continue;
                }
                for (; $i < count($occurrences); $i++) {
                    [$date, $start, $slot] = $occurrences[$i];
                    $at = self::at($date, $start);
                    if (($cursor !== null && $at->lessThanOrEqualTo($cursor)) || isset($taken[$date.'|'.$start])
                        || ($replaceable->has($number) && $at->lessThanOrEqualTo($now))) {
                        continue;
                    }
                    $desired[$number] = ['meeting_date' => $date, 'start_minute' => $start, 'end_minute' => $slot->end_minute, 'room_id' => $slot->room_id];
                    $cursor = $at;
                    $i++;
                    break;
                }
            }

            $same = fn (ClassMeeting $m, array $d) => $m->meeting_date->format('Y-m-d') === $d['meeting_date']
                && $m->start_minute === $d['start_minute'] && $m->end_minute === $d['end_minute'] && $m->room_id === $d['room_id'];
            $changed = collect($desired)->reject(fn ($d, $n) => $replaceable->has($n) && $same($replaceable[$n], $d));
            // Pertemuan yang sudah punya materi atau tugas tidak pernah dibuang (yang diganti jadwalnya tetap memakai id lama).
            $used = ClassMaterial::where('class_id', $id)->whereNotNull('meeting_id')->pluck('meeting_id');
            // Tabel tugas belum ada saat migrasi lama memanggil penyusun jadwal.
            if (Schema::hasTable('class_assignments')) {
                $used = $used->merge(ClassAssignment::where('class_id', $id)->whereNotNull('meeting_id')->pluck('meeting_id'));
            }
            $used = $used->flip();
            $obsolete = $replaceable->reject(fn (ClassMeeting $m, $n) => isset($desired[$n]) || $used->has($m->id));
            $total = $changed->count() + $obsolete->count();
            if ($dryRun || $total === 0) {
                return $total;
            }

            // Hapus dulu semua yang berubah supaya keunikan (kelas, tanggal, jam) tidak bertabrakan sementara.
            ClassMeeting::whereIn('id', $replaceable->only($changed->keys()->all())->pluck('id')->merge($obsolete->pluck('id')))->delete();
            $hasExam = fn (string $type) => ClassMeeting::where('class_id', $id)->where('exam_type', $type)->exists();
            foreach ($changed as $number => $d) {
                $old = $replaceable->get($number);
                $exam = $old?->exam_type;
                $default = [self::UTS_NUMBER => 'uts', self::UAS_NUMBER => 'uas'][$number] ?? null;
                if ($initial && $default !== null && ! $hasExam($default)) {
                    $exam = $default;
                }
                $row = new ClassMeeting($d + ['class_id' => $id, 'number' => $number, 'is_planned' => true, 'exam_type' => $exam, 'topic' => $old?->topic]);
                if ($old) {
                    $row->id = $old->id;
                }
                $row->save();
            }

            return $total;
        });
    }

    private static function at(string $date, int $minute): CarbonImmutable
    {
        return CarbonImmutable::parse($date, ClassMeeting::tz())->startOfDay()->addMinutes($minute);
    }
}
