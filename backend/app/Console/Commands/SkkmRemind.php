<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\StudentActivity;
use App\Models\User;
use App\Support\Notifier;
use App\Support\SkkmProgress;
use Illuminate\Console\Command;

/**
 * Pengingat SKKM (v1.76.0), aman dijalankan berulang karena memakai kunci notifikasi:
 * - mahasiswa aktif angkatan lama yang poinnya kurang: sekali per bulan;
 * - dosen terkait yang belum menanggapi lebih dari N hari: sekali per kegiatan;
 * - Staf PKA, jumlah pengajuan yang menunggu lebih dari N hari: sekali per pekan.
 */
class SkkmRemind extends Command
{
    protected $signature = 'skkm:remind';

    protected $description = 'Ingatkan mahasiswa, dosen terkait, dan Staf PKA soal SKKM.';

    public function handle(): int
    {
        $sent = $this->students() + $this->lecturers() + $this->staff();
        $this->info("Pengingat SKKM terkirim: {$sent}.");

        return self::SUCCESS;
    }

    private function students(): int
    {
        $cutoff = (int) now()->year - (int) config('skkm.remind_after_years');
        $students = User::where('role', Role::Mahasiswa->value)->where('status', 'aktif')->whereNotNull('entry_year')->where('entry_year', '<=', $cutoff)
            ->get(['id', 'entry_year', 'study_program_id']);
        $sent = 0;
        foreach (SkkmProgress::for($students) as $id => $p) {
            if ($p['met']) {
                continue;
            }
            $sent += Notifier::send($id, 'aktivitas', 'Poin SKKM Anda belum mencukupi',
                "Poin SKKM disetujui {$p['points']} dari minimal {$p['minPoints']} (kurang {$p['remaining']}). Poin dibutuhkan untuk tugas akhir dan yudisium.", '/aktivitas', 'skkm-low:'.now()->format('Y-m'));
        }

        return $sent;
    }

    private function lecturers(): int
    {
        $sent = 0;
        StudentActivity::with('student:id,name')->where('status', 'diajukan')->where('lecturer_status', 'menunggu')->whereNotNull('lecturer_id')
            ->where('updated_at', '<=', now()->subDays((int) config('skkm.remind_lecturer_days')))->get()
            ->each(function (StudentActivity $a) use (&$sent) {
                $sent += Notifier::send($a->lecturer_id, 'aktivitas', 'Kegiatan menunggu konfirmasi Anda',
                    "{$a->student?->name} menunggu konfirmasi Anda untuk \"{$a->title}\".", '/aktivitas-dosen', "skkm-lecturer:{$a->id}");
            });

        return $sent;
    }

    private function staff(): int
    {
        $count = StudentActivity::where('status', 'diajukan')->where('updated_at', '<=', now()->subDays((int) config('skkm.remind_staff_days')))->count();
        if ($count === 0) {
            return 0;
        }
        $staff = User::where('role', Role::StafPka->value)->where('status', 'aktif')->pluck('id');

        return Notifier::send($staff, 'aktivitas', 'Pengajuan SKKM menunggu lama',
            "{$count} pengajuan SKKM menunggu validasi lebih dari ".config('skkm.remind_staff_days').' hari.', '/akademik/aktivitas', 'skkm-pending:'.now()->format('o-\WW'));
    }
}
