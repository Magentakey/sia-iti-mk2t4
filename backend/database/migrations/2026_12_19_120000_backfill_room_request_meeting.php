<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Pengajuan ruang dari popup sebelum v1.73.2 belum tertaut ke pertemuannya. Judulnya berpola
// "Kuliah {kode} kelas {nama} pertemuan {n}"; tautkan bila kelas dan dosennya cocok (v1.73.4).
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('room_requests')->whereNull('meeting_id')->get(['id', 'title', 'requested_by']) as $r) {
            if (! preg_match('/^Kuliah (\S+) kelas (.+) pertemuan (\d+)$/', $r->title, $m)) {
                continue;
            }
            $meeting = DB::table('class_meetings as cm')
                ->join('class_offerings as c', 'c.id', '=', 'cm.class_id')
                ->join('courses as k', 'k.id', '=', 'c.course_id')
                ->where('k.code', $m[1])->where('c.name', $m[2])->where('c.lecturer_id', $r->requested_by)->where('cm.number', (int) $m[3])
                ->orderByDesc('cm.meeting_date')->value('cm.id');
            if ($meeting) {
                DB::table('room_requests')->where('id', $r->id)->update(['meeting_id' => $meeting]);
            }
        }
    }

    public function down(): void
    {
        // data saja, tidak ada yang dibatalkan
    }
};
