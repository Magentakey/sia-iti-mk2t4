<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\ActivityEvidence;
use App\Models\AdvisorAssignment;
use App\Models\AdvisoryMessage;
use App\Models\ClassForumComment;
use App\Models\ClassForumPost;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ExamSession;
use App\Models\Invoice;
use App\Models\LetterRequest;
use App\Models\PaymentProof;
use App\Models\SkkmKind;
use App\Models\StudentActivity;
use App\Models\StudentProfile;
use App\Models\StudentStatusRequest;
use App\Models\SupportActivity;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\BillingRules;
use App\Support\MeetingPlanner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mengisi antrean dan halaman setiap akun demo supaya tidak kosong (dummy, aman dijalankan ulang, tanpa tes):
 * SKKM (antrean Staf PKA dan konfirmasi dosen), surat, cuti dan berhenti studi (antrean Dosen PA dan Dekan),
 * konsultasi Dosen PA, forum kelas, jadwal UTS/UAS, biodata, kegiatan pendukung, bukti transfer, dan notifikasi staf.
 * Dipanggil dari DatabaseSeeder (lokal) sesudah DemoSeeder, DemoRamaiSeeder, dan DemoKelasSeeder.
 *
 *   php artisan db:seed --class=DemoAntreanSeeder
 */
class DemoAntreanSeeder extends Seeder
{
    /** PNG 1x1 sebagai berkas bukti contoh. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private AcademicPeriod $period;

    public function run(): void
    {
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null || User::where('username', 'mahasiswa01')->doesntExist() || ! SkkmKind::query()->exists()) {
            throw new RuntimeException('Data dasar belum ada. Jalankan dulu php artisan db:seed (lingkungan lokal) agar DemoSeeder terpasang.');
        }
        $this->period = $period;

        Model::unguarded(function () {
            $this->skkm();
            $this->letters();
            $this->statusRequests();
            $this->advisory();
            $this->forum();
            $this->exams();
            $this->profiles();
            $this->support();
            $this->proofs();
            $this->notifications();
        });
    }

    private function u(string $username): ?User
    {
        return User::where('username', $username)->first();
    }

    private function png(string $dir): array
    {
        $bytes = (string) base64_decode(self::PNG);
        $path = $dir.'/'.Str::ulid().'.png';
        Storage::disk('local')->put($path, $bytes);

        return ['file_path' => $path, 'file_name' => 'bukti-demo.png', 'file_mime' => 'image/png', 'file_size' => strlen($bytes)];
    }

    // ---- SKKM ----

    private function skkm(): void
    {
        $pka = $this->u('stafpka');
        // [mahasiswa, jenis, judul, tingkat, peran, tanggal, status, dosen, status dosen, catatan]
        $rows = [
            ['mahasiswa01', 'kepanitiaan', 'Panitia Dies Natalis ITI', 'kampus', 'Panitia acara', '2026-10-12', 'diajukan', null, null, null],
            ['mahasiswa01', 'lomba_juara', 'Juara 2 Lomba Web Nasional', 'nasional', 'Ketua tim', '2026-09-20', 'diajukan', 'dosen01', 'menunggu', null],
            ['mahasiswa01', 'seminar', 'Seminar Cloud Computing', 'kampus', 'Peserta', '2026-08-15', 'disetujui', null, null, null],
            ['mahasiswa01', 'organisasi', 'Pengurus HMTI 2025/2026', 'kampus', 'Pengurus', '2026-07-01', 'disetujui', null, null, null],
            ['mahasiswa02', 'pengabdian', 'Pengabdian Desa Digital', 'regional', 'Relawan', '2026-10-05', 'diajukan', 'dosen01', 'dikonfirmasi', null],
            ['mahasiswa02', 'publikasi', 'Publikasi Jurnal Informatika', 'nasional', 'Penulis kedua', '2026-11-02', 'diajukan', 'dosen03', 'menunggu', null],
            ['mahasiswa02', 'sertifikasi', 'Sertifikasi Dasar Jaringan', 'nasional', 'Peserta', '2026-06-18', 'disetujui', null, null, null],
            ['mahasiswa03', 'lomba', 'Lomba Hackathon Kampus', 'kampus', 'Peserta', '2026-09-09', 'ditolak', 'dosen01', 'dikonfirmasi', 'Bukti kurang jelas, unggah sertifikat yang terbaca.'],
            ['mahasiswa03', 'seminar', 'Webinar Keamanan Siber', 'kampus', 'Peserta', '2026-11-10', 'diajukan', null, null, null],
            ['mahasiswa04', 'seminar', 'Workshop Laravel', 'regional', 'Peserta', '2026-05-22', 'disetujui', null, null, null],
            ['mahasiswa04', 'narasumber', 'Narasumber Webinar Karier TI', 'kampus', 'Pembicara', '2026-07-30', 'disetujui', null, null, null],
            ['mahasiswa04', 'pengabdian', 'Bakti Sosial Kampus Mengajar', 'regional', 'Relawan', '2026-11-15', 'diajukan', 'dosen01', 'menunggu', null],
            ['mahasiswa05', 'organisasi', 'Pengurus UKM Fotografi', 'kampus', 'Anggota pengurus', '2026-10-01', 'diajukan', null, null, null],
            ['mahasiswa06', 'magang', 'Magang Pengembang Web', 'regional', 'Magang', '2026-08-01', 'diajukan', null, null, null],
            ['mahasiswa07', 'penelitian', 'Penelitian Sistem Informasi Desa', 'nasional', 'Anggota peneliti', '2026-10-25', 'diajukan', 'dosen04', 'menunggu', null],
            ['mahasiswa08', 'kepanitiaan', 'Panitia Seminar Nasional SI', 'kampus', 'Seksi acara', '2026-09-28', 'diajukan', null, null, null],
        ];
        foreach ($rows as [$who, $key, $title, $level, $role, $date, $status, $lect, $lectStatus, $note]) {
            $student = $this->u($who);
            $kind = SkkmKind::where('key', $key)->first();
            if ($student === null || $kind === null) {
                continue;
            }
            $lecturer = $lect ? $this->u($lect) : null;
            $decided = in_array($status, ['disetujui', 'ditolak'], true);
            $a = StudentActivity::firstOrCreate(['student_id' => $student->id, 'title' => $title], [
                'category' => $key, 'level' => $level, 'role_name' => $role, 'activity_date' => $date, 'description' => 'Data demo.',
                'points' => $status === 'disetujui' ? SkkmKind::pointsFor($kind, $level) : 0,
                'status' => $status, 'note' => $note,
                'decided_by' => $decided ? $pka?->id : null, 'decided_at' => $decided ? now()->subDays(5) : null,
                'lecturer_id' => $lecturer?->id, 'lecturer_status' => $lecturer ? $lectStatus : null,
                'lecturer_decided_at' => $lecturer && $lectStatus !== 'menunggu' ? now()->subDays(6) : null,
            ]);
            if ($a->wasRecentlyCreated) {
                ActivityEvidence::create(['activity_id' => $a->id] + $this->png("evidence/activity/{$a->student_id}"));
            }
        }
    }

    // ---- Surat ----

    private function letters(): void
    {
        $sa = $this->u('stafakademik');
        $rows = [
            ['mahasiswa01', 'aktif_kuliah', 'Persyaratan beasiswa', 'diproses', null],
            ['mahasiswa02', 'keterangan_nilai', 'Pengajuan pindah konsentrasi', 'diproses', null],
            ['mahasiswa03', 'pengantar_magang', 'Magang di PT Maju Bersama', 'diproses', null],
            ['mahasiswa04', 'kelakuan_baik', 'Melamar kerja paruh waktu', 'ditolak', 'Lengkapi surat permohonan dari orang tua.'],
            ['mahasiswa05', 'aktif_kuliah', 'Pengurusan kartu mahasiswa', 'dibatalkan', null],
            ['mahasiswa06', 'aktif_kuliah', 'Keperluan administrasi bank', 'diproses', null],
        ];
        foreach ($rows as [$who, $type, $purpose, $status, $note]) {
            $student = $this->u($who);
            if ($student === null) {
                continue;
            }
            $closed = $status === 'ditolak';
            LetterRequest::firstOrCreate(['student_id' => $student->id, 'type' => $type, 'purpose' => $purpose], [
                'status' => $status, 'note' => $note, 'copies' => 1,
                'decided_by' => $closed ? $sa?->id : null, 'decided_at' => $closed ? now()->subDays(2) : null,
            ]);
        }
    }

    // ---- Cuti dan berhenti studi ----

    private function statusRequests(): void
    {
        // [mahasiswa, jenis, alasan, status, catatan]
        $rows = [
            ['mhsti20', 'cuti', 'Mengikuti program magang penuh waktu di luar kota.', 'diajukan', null],
            ['mhsti21', 'cuti', 'Pemulihan kesehatan atas anjuran dokter.', 'disetujui_dosen', 'Alasan jelas, disetujui.'],
            ['mhsti22', 'berhenti_studi', 'Pindah studi ke luar negeri bersama keluarga.', 'disetujui_dosen', 'Sudah dibicarakan dengan mahasiswa.'],
            ['mhsti23', 'cuti', 'Keperluan keluarga.', 'ditolak', 'Belum melengkapi tagihan semester lalu.'],
        ];
        foreach ($rows as [$who, $type, $reason, $status, $note]) {
            $student = $this->u($who);
            $pa = $student ? AdvisorAssignment::where('student_id', $student->id)->whereNull('ended_at')->value('lecturer_id') : null;
            if ($student === null || $pa === null) {
                continue;
            }
            $decided = $status !== 'diajukan';
            StudentStatusRequest::firstOrCreate(['student_id' => $student->id, 'period_id' => $this->period->id, 'type' => $type], [
                'reason' => $reason, 'status' => $status,
                'pa_decided_by' => $decided ? $pa : null, 'pa_decided_at' => $decided ? now()->subDays(2) : null, 'pa_note' => $decided ? $note : null,
            ]);
        }
    }

    // ---- Konsultasi Dosen PA ----

    private function advisory(): void
    {
        $dosen01 = $this->u('dosen01');
        $dosen03 = $this->u('dosen03');
        $threads = [
            ['mahasiswa01', $dosen01, 'Selamat siang Pak, saya ingin konsultasi soal pilihan mata kuliah semester depan.', 'Silakan, kita bahas Kamis pukul 10.00 di ruang dosen. Bawa rencana studi kamu.', 'Baik Pak, terima kasih. Saya bawa KRS draf.'],
            ['mahasiswa02', $dosen01, 'Pak, nilai Struktur Data saya turun. Boleh minta saran belajar?', 'Coba ikut sesi asistensi dan kerjakan latihan tiap minggu. Kabari bila masih sulit.', 'Siap Pak, saya ikut sesi asistensi minggu ini.'],
            ['mahasiswa03', $dosen01, 'Pak, saya ingin menanyakan syarat mengikuti magang.', 'Syaratnya minimal 100 SKS dan IPK 2,75. Cek halaman Kegiatan pendukung.', 'Baik Pak, saya cek dulu SKS saya.'],
            ['mahasiswa04', $dosen01, 'Pak, saya mulai menyusun proposal tugas akhir. Boleh minta arahan topik?', 'Topik jaringan atau basis data cocok dengan minat kamu. Ajukan tiga judul.', 'Baik Pak, saya kirim judulnya besok.'],
            ['mahasiswa05', $dosen03, 'Bu, apakah saya boleh mengambil 21 SKS semester ini?', 'Itu tergantung IPK semester lalu. Kita cek bersama saat perwalian.', 'Baik Bu, saya hadir saat perwalian.'],
            ['mahasiswa06', $dosen03, 'Bu, saya kesulitan mengatur jadwal kuliah dan organisasi.', 'Mari bahas prioritas. Bagaimana kalau Senin sore?', 'Siap Bu, Senin sore saya datang.'],
        ];
        foreach ($threads as [$who, $lecturer, $m1, $m2, $m3]) {
            $student = $this->u($who);
            if ($student === null || $lecturer === null) {
                continue;
            }
            foreach ([[$student, $m1, 6, true], [$lecturer, $m2, 5, true], [$student, $m3, 4, false]] as [$author, $body, $daysAgo, $read]) {
                $at = now()->subDays($daysAgo);
                AdvisoryMessage::firstOrCreate(['student_id' => $student->id, 'body' => $body], [
                    'author_id' => $author->id, 'created_at' => $at, 'read_at' => $read ? $at->copy()->addHour() : null,
                ]);
            }
        }
    }

    // ---- Forum kelas ----

    private function forum(): void
    {
        $classes = ClassOffering::with('course')->where('period_id', $this->period->id)->whereNotNull('lecturer_id')->orderBy('id')->get();
        foreach ($classes as $class) {
            $students = DB::table('krs_items as i')->join('krs as k', 'k.id', '=', 'i.krs_id')->join('users as u', 'u.id', '=', 'k.student_id')
                ->where('i.class_id', $class->id)->whereIn('k.status', ['diajukan', 'disetujui_pa', 'disetujui'])
                ->orderBy('u.username')->limit(3)->pluck('k.student_id')->all();
            $code = $class->course?->code;
            $posts = [
                ["Info perkuliahan dan tata tertib $code", 'Selamat datang di kelas. Baca rencana pembelajaran, kumpulkan tugas tepat waktu, dan gunakan forum ini untuk bertanya. (Data demo)'],
                ["Diskusi: materi awal $code", 'Silakan tulis hal yang masih membingungkan dari materi pertemuan awal, nanti kita bahas bersama. (Data demo)'],
            ];
            foreach ($posts as $p => [$title, $body]) {
                $post = ClassForumPost::firstOrCreate(['class_id' => $class->id, 'title' => $title], ['user_id' => $class->lecturer_id, 'body' => $body, 'created_at' => now()->subDays(8 - $p)]);
                if (! $post->wasRecentlyCreated) {
                    continue;
                }
                foreach ($students as $n => $sid) {
                    if ($p === 0 && $n > 0) {
                        break;
                    }
                    ClassForumComment::create(['post_id' => $post->id, 'user_id' => $sid, 'body' => $p === 0 ? 'Siap, terima kasih informasinya.' : 'Saya masih bingung bagian definisi dasarnya, Pak/Bu.', 'created_at' => now()->subDays(6 - $p)->addMinutes($n)]);
                }
            }
        }
    }

    // ---- Jadwal UTS dan UAS ----

    private function exams(): void
    {
        $classes = ClassOffering::where('period_id', $this->period->id)->whereNotNull('lecturer_id')->orderBy('id')->get();
        foreach ($classes as $class) {
            foreach (['uts' => MeetingPlanner::UTS_NUMBER, 'uas' => MeetingPlanner::UAS_NUMBER] as $kind => $number) {
                $m = ClassMeeting::where('class_id', $class->id)->where('exam_type', $kind)->first()
                    ?? ClassMeeting::where('class_id', $class->id)->where('number', $number)->first()
                    ?? ($kind === 'uas' ? ClassMeeting::where('class_id', $class->id)->where('number', '>', MeetingPlanner::UTS_NUMBER)->orderByDesc('number')->first() : null);
                if ($m === null) {
                    continue;
                }
                $date = Carbon::parse($m->meeting_date)->format('Y-m-d');
                $proctor = User::where('role', Role::Dosen->value)->where('status', 'aktif')->where('id', '!=', $class->lecturer_id)
                    ->when($class->study_program_id, fn ($q) => $q->where('study_program_id', $class->study_program_id))->orderBy('username')->get()
                    ->first(fn ($d) => ! ExamSession::where('proctor_id', $d->id)->where('exam_date', $date)
                        ->where('start_minute', '<', $m->end_minute)->where('end_minute', '>', $m->start_minute)->exists());
                ExamSession::firstOrCreate(['class_id' => $class->id, 'kind' => $kind], [
                    'exam_date' => $date, 'start_minute' => $m->start_minute, 'end_minute' => $m->end_minute,
                    'room_id' => $m->room_id, 'proctor_id' => $proctor?->id,
                ]);
            }
        }
    }

    // ---- Biodata ----

    private function profiles(): void
    {
        $sa = $this->u('stafakademik');
        foreach (range(1, 8) as $i) {
            $student = $this->u(sprintf('mahasiswa%02d', $i));
            if ($student === null) {
                continue;
            }
            $validated = in_array($i, [1, 2, 4], true);
            StudentProfile::firstOrCreate(['student_id' => $student->id], [
                'birth_place' => ['Bandung', 'Depok', 'Bogor', 'Jakarta'][$i % 4], 'birth_date' => (2002 + $i % 4).'-0'.(1 + $i % 9).'-1'.($i % 9),
                'gender' => $i % 2 === 0 ? 'P' : 'L', 'religion' => 'Islam', 'address' => "Jl. Contoh Raya No. $i", 'city' => 'Depok',
                'province' => 'Jawa Barat', 'postal_code' => '1642'.$i, 'nik' => sprintf('3276%012d', 1000 + $i),
                'mother_name' => "Ibu Contoh $i", 'father_name' => "Bapak Contoh $i", 'parent_phone' => '08123456000'.$i,
                'emergency_name' => "Kerabat Contoh $i", 'emergency_phone' => '08129876000'.$i, 'school_name' => 'SMA Negeri Contoh', 'school_year' => 2020 + $i % 4,
                'validated_at' => $validated ? now()->subDays(10) : null, 'validated_by' => $validated ? $sa?->id : null,
            ]);
        }
    }

    // ---- Kegiatan pendukung ----

    private function support(): void
    {
        $prodi = $this->u('stafprodi');
        // [mahasiswa, jenis, judul, instansi, mulai, selesai, pembimbing, status, catatan]
        $rows = [
            ['mahasiswa01', 'kp', 'Kerja Praktik Pengembangan Aplikasi', 'PT Teknologi Nusantara', '2027-02-01', '2027-04-30', null, 'diajukan', null],
            ['mahasiswa02', 'kkn', 'KKN Tematik Desa Digital', 'Desa Sukamaju', '2027-07-01', '2027-08-15', null, 'diajukan', null],
            ['mahasiswa04', 'pkl', 'PKL Jaringan Pemerintah Daerah', 'Dinas Kominfo', '2026-11-01', '2027-01-31', 'dosen01', 'disetujui', 'Silakan mulai sesuai jadwal.'],
            ['mahasiswa03', 'pkm', 'PKM Aplikasi Kasir UMKM', 'Kampus ITI', '2026-10-01', '2026-12-15', null, 'ditolak', 'Proposal belum memuat anggaran.'],
            ['mahasiswa06', 'kp', 'Kerja Praktik Basis Data', 'CV Data Mandiri', '2026-06-01', '2026-08-31', 'dosen03', 'selesai', 'Laporan diterima.'],
        ];
        foreach ($rows as [$who, $type, $title, $inst, $start, $end, $sup, $status, $note]) {
            $student = $this->u($who);
            if ($student === null) {
                continue;
            }
            $decided = $status !== 'diajukan';
            SupportActivity::firstOrCreate(['student_id' => $student->id, 'type' => $type, 'title' => $title], [
                'institution' => $inst, 'start_date' => $start, 'end_date' => $end, 'supervisor_id' => $sup ? $this->u($sup)?->id : null,
                'status' => $status, 'note' => $note, 'decided_by' => $decided ? $prodi?->id : null, 'decided_at' => $decided ? now()->subDays(4) : null,
            ]);
        }
    }

    // ---- Bukti transfer ----

    private function proofs(): void
    {
        $keu = $this->u('stafkeuangan');
        $made = 0;
        foreach (Invoice::where('status', 'terbit')->where('period_id', $this->period->id)->orderBy('id')->get() as $inv) {
            if ($made >= 4) {
                break;
            }
            $student = User::find($inv->student_id);
            $remaining = $inv->total - BillingRules::paid($inv->id);
            if ($student === null || $remaining < 500000) {
                continue;
            }
            $n = $made++;
            if (PaymentProof::where('invoice_id', $inv->id)->where('sender_name', 'like', 'Orang tua %')->exists()) {
                continue;
            }
            $rejected = $n === 3;
            PaymentProof::create([
                'invoice_id' => $inv->id, 'student_id' => $student->id, 'amount' => min($remaining, 1000000 * ($n + 1)),
                'transferred_at' => now()->subDays(2 + $n)->toDateString(), 'sender_name' => 'Orang tua '.$student->name, 'sender_bank' => ['BNI', 'BCA', 'Mandiri', 'BRI'][$n],
                'note' => 'Pembayaran angsuran (data demo).',
                'status' => $rejected ? PaymentProof::DITOLAK : PaymentProof::MENUNGGU,
                'decision_note' => $rejected ? 'Nominal tidak sesuai dengan mutasi rekening.' : null,
                'decided_by' => $rejected ? $keu?->id : null, 'decided_at' => $rejected ? now()->subDay() : null,
            ] + $this->png("payment-proofs/{$student->id}"));
        }
    }

    // ---- Notifikasi akun staf dan dosen ----

    private function notifications(): void
    {
        $rows = [
            ['stafpka', 'aktivitas', 'Pengajuan SKKM menunggu validasi', 'Ada pengajuan SKKM mahasiswa yang menunggu keputusan Anda.', '/akademik/aktivitas'],
            ['stafpka', 'aktivitas', 'Pengajuan SKKM sudah dikonfirmasi dosen', 'Dosen terkait sudah mengonfirmasi satu pengajuan SKKM.', '/akademik/aktivitas'],
            ['dosen01', 'aktivitas', 'Konfirmasi kegiatan SKKM', 'Mahasiswa menunjuk Anda sebagai dosen terkait kegiatan SKKM.', '/aktivitas-dosen'],
            ['dosen01', 'konsultasi', 'Pesan baru dari mahasiswa bimbingan', 'Ada pesan konsultasi yang belum dibaca.', '/konsultasi'],
            ['dosen03', 'aktivitas', 'Konfirmasi kegiatan SKKM', 'Mahasiswa menunjuk Anda sebagai dosen terkait kegiatan SKKM.', '/aktivitas-dosen'],
            ['dosen03', 'status', 'Pengajuan cuti menunggu keputusan', 'Mahasiswa bimbingan Anda mengajukan cuti akademik.', '/status-semester'],
            ['stafakademik', 'surat', 'Pengajuan surat baru', 'Ada pengajuan surat mahasiswa yang menunggu diproses.', '/akademik/surat'],
            ['stafprodi', 'kegiatan', 'Pengajuan kegiatan pendukung', 'Mahasiswa prodi Anda mengajukan kegiatan pendukung.', '/akademik/kegiatan'],
            ['stafkeuangan', 'tagihan', 'Bukti transfer menunggu verifikasi', 'Ada bukti transfer mahasiswa yang menunggu keputusan.', '/keuangan/tagihan'],
            ['dekan', 'status', 'Pengajuan cuti dan berhenti studi', 'Ada pengajuan yang menunggu keputusan tahap 2.', '/akademik/status-semester'],
            ['pimpinan', 'pembelajaran', 'Ringkasan laporan tersedia', 'Laporan agregat periode aktif siap dilihat.', '/laporan'],
            ['admin', 'pembelajaran', 'Data demo lengkap dimuat', 'Seeder demo selesai. Cek audit log untuk aktivitas terbaru.', '/admin/audit-log'],
        ];
        foreach ($rows as $i => [$who, $kind, $title, $body, $url]) {
            $user = $this->u($who);
            if ($user === null) {
                continue;
            }
            UserNotification::firstOrCreate(['user_id' => $user->id, 'dedupe_key' => 'demo-antrean-'.$i], [
                'kind' => $kind, 'title' => $title, 'body' => $body, 'url' => $url, 'read_at' => null, 'created_at' => now()->subHours(3 + $i),
            ]);
        }
    }
}
