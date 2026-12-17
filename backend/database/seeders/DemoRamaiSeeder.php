<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicEvent;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\Announcement;
use App\Models\BillingRate;
use App\Models\BillingWaiver;
use App\Models\ClassAssignment;
use App\Models\ClassMaterial;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Krs;
use App\Models\Payment;
use App\Models\StudyProgram;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\MeetingPlanner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data demo yang jauh lebih ramai (dummy, aman dijalankan ulang): puluhan mahasiswa dengan KRS, tagihan, materi, dan
 * notifikasi di semua kelas periode aktif, ditambah pengumuman dan kegiatan akademik. Tidak mengubah data DemoSeeder.
 *
 *   php artisan db:seed --class=DemoRamaiSeeder     (setelah DemoSeeder, yaitu php artisan db:seed di lingkungan lokal)
 *
 * Akun: mhsti01 sampai mhsti36 (TI) dan mhssi01 sampai mhssi12 (SI), sandi "password". Tiga akun TI terakhir nonaktif.
 * Ringkasan ada di docs/demo-data.md.
 */
class DemoRamaiSeeder extends Seeder
{
    public const TI_COUNT = 36;

    public const SI_COUNT = 12;

    public const INACTIVE_TI = 3;

    private const FIRST = ['Adi', 'Budi', 'Citra', 'Dewi', 'Eko', 'Fajar', 'Gita', 'Hana', 'Indra', 'Joko', 'Kiki', 'Lestari', 'Made', 'Nadia', 'Omar', 'Putri', 'Qori', 'Rizky', 'Sari', 'Tono', 'Umar', 'Vina', 'Wawan', 'Yuni'];

    private const LAST = ['Pratama', 'Santoso', 'Wijaya', 'Lestari', 'Hidayat', 'Nugroho', 'Saputra', 'Rahman', 'Kusuma', 'Utami', 'Firmansyah', 'Maulana', 'Permata', 'Setiawan', 'Anggraini', 'Susanto'];

    /** Mata kuliah periode aktif per angkatan (semester ganjil). */
    private const TI_PLAN = [
        2025 => ['UM101', 'UM102', 'IF101', 'IF103'],
        2024 => ['IF102', 'IF201', 'IF202', 'IF203'],
        2023 => ['IF301', 'IF302', 'IF303', 'IF401'],
    ];

    private const SI_PLAN = [2025 => ['SI101', 'SI102'], 2024 => ['SI201'], 2023 => ['SI301']];

    /** @var array<string, int> kursi terpakai per kelas selama seeder berjalan */
    private array $seats = [];

    public function run(): void
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();
        $ti = StudyProgram::where('code', 'TI')->first();
        $si = StudyProgram::where('code', 'SI')->first();
        if ($period === null || $ti === null || $si === null || ! ClassOffering::where('period_id', $period->id)->exists()) {
            throw new RuntimeException('Data dasar belum ada. Jalankan dulu php artisan db:seed (lingkungan lokal) agar DemoSeeder terpasang.');
        }

        $students = array_merge($this->students($ti, 'ti', self::TI_COUNT), $this->students($si, 'si', self::SI_COUNT));
        $this->advisors($students);
        $this->krs($period, $students);
        $this->billing($period, $students);
        $this->materials($period);
        $this->notifications($students);
        $this->announcements();
        $this->events();
        $this->seatCounters($period);
    }

    // ---- Mahasiswa ----

    /** @return list<User> */
    private function students(StudyProgram $prodi, string $slug, int $count): array
    {
        $out = [];
        for ($n = 1; $n <= $count; $n++) {
            $year = [2025, 2024, 2023][($n - 1) % 3];
            $username = sprintf('mhs%s%02d', $slug, $n);
            $inactive = $slug === 'ti' && $n > $count - self::INACTIVE_TI;
            $name = self::FIRST[($n * 7 + ($slug === 'si' ? 3 : 0)) % count(self::FIRST)].' '.self::LAST[($n * 5 + 2) % count(self::LAST)];
            $user = User::firstOrCreate(['username' => $username], [
                'name' => $name, 'email' => $username.'@contoh.ac.id', 'password' => 'password', 'role' => Role::Mahasiswa,
                'status' => $inactive ? 'nonaktif' : 'aktif', 'study_program_id' => $prodi->id,
                'identity_number' => sprintf('R%02d%s%03d', $year % 100, $slug === 'ti' ? '11' : '12', $n),
            ]);
            $user->forceFill(['entry_year' => $year])->save();
            $out[] = $user;
        }

        return $out;
    }

    private function advisors(array $students): void
    {
        $pool = fn (StudyProgram|string $code, string $fallback) => AdvisorAssignment::whereNull('ended_at')
            ->join('users', 'users.id', '=', 'advisor_assignments.lecturer_id')
            ->where('users.study_program_id', StudyProgram::where('code', $code)->value('id'))
            ->distinct()->pluck('advisor_assignments.lecturer_id')->all() ?: [User::where('username', $fallback)->value('id')];
        $tiPool = $pool('TI', 'dosen01');
        $siPool = $pool('SI', 'dosen04');

        foreach ($students as $i => $s) {
            if ($s->status !== 'aktif' || AdvisorAssignment::where('student_id', $s->id)->whereNull('ended_at')->exists()) {
                continue;
            }
            $list = $s->study_program_id === StudyProgram::where('code', 'TI')->value('id') ? $tiPool : $siPool;
            AdvisorAssignment::create(['student_id' => $s->id, 'lecturer_id' => $list[$i % count($list)]]);
        }
    }

    // ---- KRS ----

    private function krs(AcademicPeriod $period, array $students): void
    {
        $tiId = StudyProgram::where('code', 'TI')->value('id');
        $headTi = User::where('role', Role::StafProdi->value)->where('study_program_id', $tiId)->value('id');
        $headSi = User::where('role', Role::StafProdi->value)->where('study_program_id', StudyProgram::where('code', 'SI')->value('id'))->value('id');

        // Kursi yang sudah dipakai KRS lain (data DemoSeeder) dihitung dulu supaya kuota tidak terlampaui.
        foreach (DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')->where('k.period_id', $period->id)
            ->whereIn('k.status', Krs::HOLDING)->selectRaw('i.class_id, COUNT(*) as n')->groupBy('i.class_id')->get() as $row) {
            $this->seats[$row->class_id] = (int) $row->n;
        }

        // Pola status per urutan: 60% disetujui, sisanya diajukan, disetujui PA, draf, ditolak.
        $statuses = [Krs::DISETUJUI, Krs::DISETUJUI, Krs::DISETUJUI, Krs::DISETUJUI, Krs::DISETUJUI, Krs::DISETUJUI,
            Krs::DIAJUKAN, Krs::DISETUJUI_PA, Krs::DRAF, Krs::DITOLAK];
        $k = 0;
        foreach ($students as $i => $s) {
            if ($s->status !== 'aktif') {
                continue;
            }
            $isTi = $s->study_program_id === $tiId;
            $codes = ($isTi ? self::TI_PLAN : self::SI_PLAN)[$s->entry_year] ?? [];
            $status = $statuses[$k++ % count($statuses)];
            $holds = in_array($status, Krs::HOLDING, true);
            $classIds = [];
            foreach ($codes as $code) {
                $class = $this->pickClass($period, $code, $s->study_program_id, $i, $holds);
                if ($class !== null) {
                    $classIds[] = $class->id;
                }
            }
            if ($classIds === []) {
                continue;
            }

            $advisor = AdvisorAssignment::where('student_id', $s->id)->whereNull('ended_at')->value('lecturer_id');
            $at = now()->subDays(3 + ($i % 9));
            $extra = ['status' => $status];
            if ($status !== Krs::DRAF) {
                $extra += ['submitted_at' => $at];
            }
            if (in_array($status, [Krs::DISETUJUI_PA, Krs::DISETUJUI, Krs::DITOLAK], true)) {
                $extra += ['pa_decided_by' => $advisor, 'pa_decided_at' => $at, 'pa_note' => $status === Krs::DITOLAK ? 'Kurangi beban, sesuaikan dengan rencana studi.' : 'Sesuai rencana studi.'];
            }
            if ($status === Krs::DISETUJUI) {
                $extra += ['head_decided_by' => $isTi ? $headTi : $headSi, 'head_decided_at' => $at];
            }
            $krs = Krs::firstOrCreate(['student_id' => $s->id, 'period_id' => $period->id], $extra);
            if ($krs->wasRecentlyCreated) {
                $krs->classes()->sync($classIds);
            }
        }
    }

    /** Kelas A atau B bergantian; kelas yang sudah penuh dilewati (kecuali KRS tidak menahan kursi). */
    private function pickClass(AcademicPeriod $period, string $code, string $prodiId, int $i, bool $holds): ?ClassOffering
    {
        $classes = ClassOffering::whereHas('course', fn ($q) => $q->where('code', $code))->where('period_id', $period->id)
            ->where('study_program_id', $prodiId)->orderBy('name')->get();
        if ($classes->isEmpty()) {
            return null;
        }
        $ordered = $classes->count() > 1 && $i % 2 === 1 ? $classes->reverse()->values() : $classes->values();
        foreach ($ordered as $c) {
            if (! $holds) {
                return $c;
            }
            if (($this->seats[$c->id] ?? 0) < $c->quota) {
                $this->seats[$c->id] = ($this->seats[$c->id] ?? 0) + 1;

                return $c;
            }
        }

        return null;
    }

    // ---- Tagihan ----

    private function billing(AcademicPeriod $period, array $students): void
    {
        $keu = User::where('username', 'stafkeuangan')->first();
        if ($keu === null) {
            return;
        }
        foreach ($students as $i => $s) {
            if ($s->status !== 'aktif') {
                continue;
            }
            $rates = BillingRate::where('study_program_id', $s->study_program_id)->where('period_id', $period->id)->orderBy('name')->get();
            if ($rates->isEmpty()) {
                continue;
            }
            $total = (int) $rates->sum('amount');
            // 0 sampai 3 lunas, 4 dan 5 sebagian, 6 dan 7 belum bayar, 8 draf, 9 belum bayar tetapi berdispensasi.
            $slot = $i % 10;
            $status = $slot === 8 ? 'draf' : Invoice::TERBIT;
            $inv = Invoice::firstOrCreate(['student_id' => $s->id, 'period_id' => $period->id, 'status' => $status], [
                'total' => $total, 'issued_at' => $status === 'draf' ? null : now(), 'issued_by' => $status === 'draf' ? null : $keu->id,
            ]);
            if (! $inv->wasRecentlyCreated) {
                continue;
            }
            foreach ($rates as $r) {
                InvoiceItem::create(['invoice_id' => $inv->id, 'name' => $r->name, 'amount' => $r->amount]);
            }
            $paid = match (true) {
                $slot <= 3 => $total,
                $slot <= 5 => intdiv($total, 2),
                default => 0,
            };
            if ($paid > 0) {
                Payment::create(['invoice_id' => $inv->id, 'kind' => 'bayar', 'amount' => $paid, 'paid_at' => now()->subDays($i % 12)->toDateString(),
                    'method' => $slot % 2 === 0 ? 'transfer' : 'tunai', 'reference' => 'RAMAI-'.strtoupper($s->username).'-1', 'recorded_by' => $keu->id]);
            }
            if ($slot === 9) {
                BillingWaiver::firstOrCreate(['student_id' => $s->id, 'period_id' => $period->id], ['reason' => 'Menunggu pencairan beasiswa (data contoh).', 'granted_by' => $keu->id]);
            }
        }
    }

    // ---- Materi dan tugas ----

    private function materials(AcademicPeriod $period): void
    {
        $classes = ClassOffering::with('course')->where('period_id', $period->id)->get();
        foreach ($classes as $c) {
            if ($c->lecturer_id === null || ClassMaterial::where('class_id', $c->id)->exists() || ClassAssignment::where('class_id', $c->id)->exists()) {
                continue;
            }
            // Materi dan tugas wajib menempel pada pertemuan; kelas tanpa jadwal dilewati.
            MeetingPlanner::sync($c);
            $meetings = ClassMeeting::where('class_id', $c->id)->orderBy('number')->pluck('id', 'number');
            if ($meetings->isEmpty()) {
                continue;
            }
            $code = $c->course?->code;
            $name = $c->course?->name;
            $items = [
                ['materi', "Pengantar {$name}", "Gambaran umum, tujuan, dan penilaian mata kuliah {$name}.", "https://contoh.ac.id/materi/{$code}/pengantar", null, 40],
                ['materi', "Bahan bacaan minggu 1 {$code}", 'Baca bab 1 dan 2 sebelum pertemuan berikutnya.', null, null, 30],
                ['materi', "Slide pertemuan 2 {$code}", null, "https://contoh.ac.id/slide/{$code}/2", null, 20],
                ['tugas', "Tugas 1 {$name}", 'Kerjakan soal latihan 1 sampai 5 dan kumpulkan lewat dosen.', null, now()->addDays(7), 15],
                ['tugas', "Tugas 2 {$name}", 'Buat ringkasan satu halaman dari materi minggu ini.', null, now()->addDays(21), 5],
                ['tugas', "Kuis mandiri {$code}", 'Kuis latihan, sudah lewat tenggat (contoh tugas lama).', null, now()->subDays(5), 25],
            ];
            foreach ($items as $n => [$kind, $title, $body, $url, $due, $daysAgo]) {
                $model = $kind === 'tugas' ? ClassAssignment::class : ClassMaterial::class;
                $m = $model::create(($kind === 'tugas' ? [] : ['kind' => $kind]) + [
                    'class_id' => $c->id, 'meeting_id' => $meetings[[1, 1, 2, 1, 3, 2][$n]] ?? $meetings->first(), 'title' => mb_substr($title, 0, 150), 'body' => $body, 'url' => $url,
                    'due_at' => $due?->setTimezone('Asia/Jakarta')->setTime(23, 59)->utc(), 'created_by' => $c->lecturer_id,
                ]);
                $m->forceFill(['created_at' => now()->subDays($daysAgo), 'updated_at' => now()->subDays($daysAgo)])->save();
            }
        }
    }

    // ---- Notifikasi ----

    private function notifications(array $students): void
    {
        foreach ($students as $i => $s) {
            if ($s->status !== 'aktif') {
                continue;
            }
            foreach ([['Materi baru', 'Dosen menambahkan materi baru di salah satu kelas Anda.', '/materi-kelas', null], ['Pengumuman kampus', 'Ada pengumuman baru dari Akademik.', '/pengumuman', now()->subDay()]] as $j => [$title, $body, $url, $readAt]) {
                if ($i % 3 === 0 && $j === 1) {
                    $readAt = null;
                }
                UserNotification::firstOrCreate(['user_id' => $s->id, 'dedupe_key' => "ramai-{$s->username}-{$j}"], [
                    'kind' => 'pembelajaran', 'title' => $title, 'body' => $body, 'url' => $url, 'read_at' => $j === 0 ? null : $readAt,
                ]);
            }
        }
    }

    // ---- Pengumuman dan kegiatan ----

    private function announcements(): void
    {
        $author = User::where('username', 'stafakademik')->first();
        if ($author === null) {
            return;
        }
        $rows = [
            ['Jadwal ujian tengah semester dirilis', 'Jadwal UTS sudah tersedia di menu Jadwal. Periksa kelas Anda dan laporkan bentrok ke Akademik.', 'semua'],
            ['Batas pembayaran SPP', 'Tagihan yang belum lunas menahan pengajuan KRS dan kartu ujian. Hubungi Keuangan bila perlu dispensasi.', Role::Mahasiswa->value],
            ['Pengisian nilai dan kunci kelas', 'Dosen diminta mengunci nilai kelas paling lambat satu minggu setelah UAS.', Role::Dosen->value],
            ['Antrean persetujuan KRS', 'Staf Prodi dan Dosen PA diminta memproses KRS yang masuk setiap hari kerja.', Role::StafProdi->value],
            ['Rekonsiliasi pembayaran akhir bulan', 'Catat seluruh pembayaran sebelum tanggal 28 agar status registrasi akurat.', Role::StafKeuangan->value],
            ['Kuliah umum teknologi AI', 'Terbuka untuk semua prodi, Aula utama. Daftar lewat Akademik.', 'semua'],
            ['Pemeliharaan sistem malam hari', 'SIA tidak dapat diakses sekitar 30 menit pada pukul 23.00 WIB.', 'semua'],
        ];
        foreach ($rows as $n => [$title, $body, $audience]) {
            if (Announcement::where('title', $title)->exists()) {
                continue;
            }
            $a = (new Announcement)->forceFill(['author_id' => $author->id, 'title' => $title, 'body' => $body, 'audience' => $audience]);
            $a->created_at = now()->subDays($n * 2);
            $a->updated_at = now()->subDays($n * 2);
            $a->save();
        }
    }

    private function events(): void
    {
        $by = User::where('username', 'stafakademik')->value('id');
        $rows = [
            ['Batas pengajuan cuti akademik', 'kegiatan', '2027-02-26', '2027-02-26', null],
            ['Workshop penulisan skripsi', 'seminar', '2027-03-10', '2027-03-10', 'Untuk mahasiswa semester akhir.'],
            ['Sidang proposal gelombang 1', 'ujian', '2027-03-15', '2027-03-17', null],
            ['Pengumuman beasiswa semester genap', 'kegiatan', '2027-04-05', '2027-04-05', null],
            ['Yudisium periode ganjil', 'kegiatan', '2027-05-14', '2027-05-14', null],
            ['Wisuda', 'kegiatan', '2027-06-12', '2027-06-12', 'Lokasi dan teknis diumumkan menyusul.'],
        ];
        foreach ($rows as [$title, $kind, $start, $end, $desc]) {
            AcademicEvent::firstOrCreate(['title' => $title, 'start_date' => $start], ['kind' => $kind, 'end_date' => $end, 'description' => $desc, 'created_by' => $by]);
        }
    }

    // ---- Kursi ----

    private function seatCounters(AcademicPeriod $period): void
    {
        DB::statement("UPDATE class_offerings c SET filled = (SELECT COUNT(*) FROM krs_items i JOIN krs k ON k.id = i.krs_id WHERE i.class_id = c.id AND k.status IN ('diajukan','disetujui_pa','disetujui')) WHERE c.period_id = ?", [$period->id]);
    }
}
