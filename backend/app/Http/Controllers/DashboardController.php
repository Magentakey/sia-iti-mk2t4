<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\AdvisorAssignment;
use App\Models\AdvisoryMessage;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\FinalProject;
use App\Models\GradeCorrection;
use App\Models\GraduationRequest;
use App\Models\Invoice;
use App\Models\Krs;
use App\Models\LetterRequest;
use App\Models\LetterType;
use App\Models\StudentActivity;
use App\Models\StudentStatusRequest;
use App\Models\SupportActivity;
use App\Models\User;
use App\Models\UserNotification;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\BillingRules;
use App\Support\StudentStatus;
use App\Support\Transcript;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Beranda ringkas per role. Semua angka dihitung server dari data pemilik sesi; klien tidak mengirim id apa pun (E-02).
 * `tasks` berisi hal yang menunggu tindakan role itu, lengkap dengan tautan halaman.
 */
class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $period = AcademicPeriod::where('status', 'aktif')->first();

        $data = [
            'period' => $period ? ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"] : null,
            'unreadNotifications' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
            'announcements' => Announcement::with('author:id,name')->whereIn('audience', ['semua', $user->role->value])
                ->orderByDesc('created_at')->orderByDesc('id')->limit(3)->get()->map(fn ($a) => AnnouncementController::item($a, $user))->all(),
            'today' => [],
            'tasks' => $this->tasks($user),
        ];

        if (in_array($user->role, [Role::Mahasiswa, Role::Dosen], true)) {
            $data['today'] = $this->today($request);
        }
        if ($user->role === Role::Mahasiswa) {
            $data['student'] = $this->student($user, $period);
        }

        return ApiResponse::success($data);
    }

    /** Jadwal hari ini (zona kampus), dari jadwal pembelajaran yang sama dengan halaman Jadwal. */
    private function today(Request $request): array
    {
        $payload = app(ScheduleController::class)->learning($request->duplicate([]))->getData(true)['data'];
        $today = ClassMeeting::now()->toDateString();

        return array_values(array_filter($payload['entries'] ?? [], fn ($e) => $e['date'] === $today));
    }

    private function student(User $user, ?AcademicPeriod $period): array
    {
        $out = ['krsStatus' => null, 'gpa' => Transcript::visibleGpa($user), 'passedCredits' => Transcript::visiblePassedCredits($user),
            'billing' => null, 'attendanceWarnings' => [], 'pendingEvaluations' => Transcript::pendingEvaluations($user->id)];

        if ($period) {
            $out['krsStatus'] = Krs::where('student_id', $user->id)->where('period_id', $period->id)->value('status');
            $invoice = Invoice::where('student_id', $user->id)->where('period_id', $period->id)->where('status', Invoice::TERBIT)->first();
            if ($invoice) {
                $paid = BillingRules::paid($invoice->id);
                $out['billing'] = ['state' => BillingRules::state($invoice->total, $paid), 'total' => (int) $invoice->total, 'remaining' => max(0, (int) $invoice->total - $paid)];
            }
            $classes = DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')->join('class_offerings as c', 'c.id', '=', 'krs_items.class_id')
                ->join('courses as k', 'k.id', '=', 'c.course_id')
                ->where('krs.student_id', $user->id)->where('krs.status', 'disetujui')->where('c.period_id', $period->id)
                ->get(['c.id', 'k.name']);
            foreach ($classes as $c) {
                $stat = AttendanceStats::summarize(ClassMeeting::where('class_id', $c->id)->get(), [$user->id])[$user->id];
                if ($stat['percent'] !== null && $stat['percent'] < Attendance::MIN_PERCENT) {
                    $out['attendanceWarnings'][] = ['classId' => $c->id, 'courseName' => $c->name, 'percent' => $stat['percent']];
                }
            }
        }
        $open = StudentStatusRequest::where('student_id', $user->id)->whereIn('status', StudentStatusRequest::OPEN)->first();
        $out['statusRequest'] = $open ? ['type' => $open->type, 'status' => $open->status] : null;
        $out['onLeave'] = $period !== null && StudentStatus::onLeave($user, $period);
        $out['unreadAdvisory'] = AdvisoryMessage::where('student_id', $user->id)->where('author_id', '!=', $user->id)->whereNull('read_at')->count();
        $out['openLetters'] = LetterRequest::where('student_id', $user->id)->whereIn('status', ['diproses', 'selesai'])->count();

        return $out;
    }

    /** @return array<int, array{label:string,count:int,url:string}> hanya yang jumlahnya lebih dari nol */
    private function tasks(User $user): array
    {
        $rows = match ($user->role) {
            Role::StafAkademik => [
                ['Pengajuan surat diproses', LetterRequest::where('status', 'diproses')->count(), '/akademik/surat'],
                ['Pengajuan yudisium menunggu keputusan', GraduationRequest::where('status', 'diajukan')->count(), '/akademik/yudisium'],
                ['Biodata menunggu validasi', $this->biodataPending(), '/akademik/biodata'],
                ['Kegiatan pendukung menunggu keputusan', SupportActivity::where('status', 'diajukan')->count(), '/akademik/kegiatan'],
            ],
            Role::StafPka => [
                ['Pengajuan SKKM menunggu validasi', StudentActivity::where('status', 'diajukan')->count(), '/akademik/aktivitas'],
            ],
            Role::Admin => [
                ['Pengajuan surat diproses', LetterRequest::where('status', 'diproses')->count(), '/akademik/surat'],
            ],
            Role::StafProdi => $this->prodiTasks($user),
            Role::Dosen => $this->lecturerTasks($user),
            Role::Dekan => [
                ['Pengajuan status semester menunggu Dekan', StudentStatusRequest::where('status', 'disetujui_dosen')->count(), '/akademik/status-semester'],
            ],
            default => [],
        };

        return array_values(array_map(fn ($r) => ['label' => $r[0], 'count' => $r[1], 'url' => $r[2]], array_filter($rows, fn ($r) => $r[1] > 0)));
    }

    /** Antrean Staf Prodi: hanya mahasiswa dan kelas prodinya sendiri (I-02). Tanpa prodi, tidak ada apa pun. */
    private function prodiTasks(User $user): array
    {
        $program = $user->study_program_id;
        if ($program === null) {
            return [];
        }
        $students = fn () => User::where('study_program_id', $program)->select('id');

        return [
            ['KRS menunggu validasi Staf Prodi', Krs::where('status', Krs::DISETUJUI_PA)
                ->whereIn('student_id', $students()->where('status', 'aktif'))->count(), '/akademik/persetujuan-krs'],
            ['Koreksi nilai menunggu keputusan', GradeCorrection::where('status', 'diajukan')
                ->whereHas('classGrade.classOffering', fn ($q) => $q->where('study_program_id', $program))->count(), '/akademik/koreksi-nilai'],
            ['Proposal tugas akhir menunggu keputusan', FinalProject::where('status', 'diajukan')->whereIn('student_id', $students())->count(), '/akademik/tugas-akhir'],
            // defense_at disimpan sebagai jam dinding kampus, jadi dibandingkan dengan jam kampus.
            ['Sidang menunggu hasil', FinalProject::where('status', 'sidang_terjadwal')->whereIn('student_id', $students())
                ->where('defense_at', '<=', ClassMeeting::now()->format('Y-m-d H:i:s'))->count(), '/akademik/tugas-akhir'],
            ['Pengajuan surat diproses', LetterRequest::where('status', 'diproses')
                ->whereIn('type', LetterType::where('prodi_can_process', true)->select('code'))
                ->whereIn('student_id', $students())->count(), '/akademik/surat'],
            ['Kegiatan pendukung menunggu keputusan', SupportActivity::where('status', 'diajukan')->whereIn('student_id', $students())->count(), '/akademik/kegiatan'],
        ];
    }

    /** Antrean Dosen: hanya mahasiswa bimbingan PA aktifnya. */
    private function lecturerTasks(User $user): array
    {
        $advisees = fn () => AdvisorAssignment::where('lecturer_id', $user->id)->whereNull('ended_at')->select('student_id');

        return [
            ['KRS menunggu validasi Anda', Krs::where('status', Krs::DIAJUKAN)->whereIn('student_id', $advisees())
                ->whereIn('student_id', User::where('status', 'aktif')->select('id'))->count(), '/akademik/persetujuan-krs'],
            ['Pengajuan status semester menunggu Anda', StudentStatusRequest::where('status', 'diajukan')->whereIn('student_id', $advisees())->count(), '/akademik/status-semester'],
            ['Kegiatan SKKM menunggu konfirmasi Anda', StudentActivity::where('lecturer_id', $user->id)->where('status', 'diajukan')->where('lecturer_status', 'menunggu')->count(), '/aktivitas-dosen'],
            ['Pesan konsultasi belum dibaca', AdvisoryMessage::whereNull('read_at')->whereColumn('author_id', 'student_id')->whereIn('student_id', $advisees())->count(), '/konsultasi'],
        ];
    }

    /** Sama dengan filter "perlu_validasi" di daftar biodata: mahasiswa aktif, biodata terisi, belum divalidasi. */
    private function biodataPending(): int
    {
        return DB::table('users as u')->join('student_profiles as p', 'p.student_id', '=', 'u.id')
            ->where('u.role', Role::Mahasiswa->value)->where('u.status', 'aktif')->whereNull('p.validated_at')->count();
    }
}
