<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Krs;
use App\Models\StudyProgram;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\Audit;
use App\Support\CsvExport;
use App\Support\GradeScale;
use App\Support\Transcript;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Laporan agregat per prodi dan periode (I-02). Hanya angka ringkasan, tidak ada data per orang. Pimpinan hanya
 * melihat agregat: kelompok kurang dari MIN_GROUP orang disamarkan (`suppressed`) supaya angka tidak bisa dipakai
 * mengenali individu. Staf Prodi hanya prodinya (prodi lain 404); Staf Akademik dan Admin lintas prodi.
 */
class ReportController extends Controller
{
    /** Ukuran kelompok minimal agar rata-rata dan sebaran ditampilkan kepada Pimpinan. */
    public const MIN_GROUP = 5;

    public function overview(Request $request): JsonResponse
    {
        $input = $request->validate([
            'periodId' => ['nullable', 'string', 'ulid'],
            'prodiId' => ['nullable', 'string', 'ulid'],
        ]);
        $user = $request->user();

        $period = ! empty($input['periodId'])
            ? AcademicPeriod::find($input['periodId'])
            : AcademicPeriod::where('status', 'aktif')->first();
        if (! empty($input['periodId']) && ! $period) {
            throw new ModelNotFoundException;
        }

        $programs = StudyProgram::orderBy('code');
        if ($user->role === Role::StafProdi) {
            if (! empty($input['prodiId']) && $input['prodiId'] !== $user->study_program_id) {
                throw new ModelNotFoundException;
            }
            $programs->where('id', $user->study_program_id ?? '');
        } elseif (! empty($input['prodiId'])) {
            $programs->where('id', $input['prodiId']);
            if (! StudyProgram::whereKey($input['prodiId'])->exists()) {
                throw new ModelNotFoundException;
            }
        }
        $masking = $user->role === Role::Pimpinan;

        $rows = $programs->get()->map(fn (StudyProgram $p) => $this->programRow($p, $period, $masking))->all();
        Audit::record('report.view', actor: $user, request: $request, objectType: 'report', objectId: $period?->id ?? 'none', new: ['prodiId' => $input['prodiId'] ?? null]);

        return ApiResponse::success([
            'period' => $period ? ['id' => $period->id, 'academicYear' => $period->academic_year, 'semester' => $period->semester, 'status' => $period->status] : null,
            'minGroup' => $masking ? self::MIN_GROUP : null,
            'programs' => $rows,
            'totals' => $this->totals($rows),
        ]);
    }

    /**
     * Unduh rekap KHS per mahasiswa untuk satu periode (CSV): SKS dan IPS periode, SKS lulus dan IPK kumulatif, jumlah
     * nilai tunda. Hanya mahasiswa yang punya nilai terkunci pada periode itu. Data per orang, jadi tidak untuk
     * Pimpinan atau Dekan; Staf Prodi hanya prodinya (prodi lain 404).
     */
    public function gradesExport(Request $request)
    {
        $input = $request->validate([
            'periodId' => ['nullable', 'string', 'ulid'],
            'prodiId' => ['nullable', 'string', 'ulid'],
        ]);
        $user = $request->user();

        $prodiId = $input['prodiId'] ?? null;
        if ($user->role === Role::StafProdi) {
            if ($prodiId !== null && $prodiId !== $user->study_program_id) {
                throw new ModelNotFoundException;
            }
            $prodiId = $user->study_program_id ?? '';
        } elseif ($prodiId !== null && ! StudyProgram::whereKey($prodiId)->exists()) {
            throw new ModelNotFoundException;
        }

        $period = ! empty($input['periodId'])
            ? AcademicPeriod::findOrFail($input['periodId'])
            : AcademicPeriod::where('status', 'aktif')->first();
        if (! $period) {
            return ApiResponse::error('Belum ada periode aktif. Pilih periode.', 422, 'no_active_period');
        }

        $students = DB::table('class_grades as g')
            ->join('class_offerings as c', 'c.id', '=', 'g.class_id')
            ->join('users as u', 'u.id', '=', 'g.student_id')
            ->leftJoin('study_programs as sp', 'sp.id', '=', 'u.study_program_id')
            ->where('c.period_id', $period->id)
            ->when($prodiId !== null, fn ($q) => $q->where('u.study_program_id', $prodiId))
            ->distinct()->orderBy('u.identity_number')
            ->get(['u.id', 'u.identity_number', 'u.name', 'sp.code as prodi'])
            ->all();

        $label = "{$period->academic_year} {$period->semester}";
        $rows = array_map(function ($s) use ($period, $label) {
            $t = Transcript::for($s->id);
            $sem = collect($t['semesters'])->firstWhere('periodId', $period->id);

            return [$s->identity_number, $s->name, $s->prodi, $label, $sem['credits'] ?? 0, $sem['gpa'] ?? null, $sem['cumulativeCredits'] ?? 0, $sem['cumulativeGpa'] ?? null, count($t['deferred'])];
        }, $students);
        Audit::record('report.export', actor: $user, request: $request, objectType: 'report', objectId: $period->id, new: ['kind' => 'khs-rekap', 'prodiId' => $prodiId, 'rows' => count($rows)]);

        $header = ['NIM', 'Nama', 'Prodi', 'Periode', 'SKS periode', 'IPS', 'SKS lulus kumulatif', 'IPK kumulatif', 'Nilai tunda'];

        return CsvExport::response("rekap-khs-{$period->academic_year}-{$period->semester}", CsvExport::render($header, $rows));
    }

    private function programRow(StudyProgram $p, ?AcademicPeriod $period, bool $masking): array
    {
        $students = User::where('role', Role::Mahasiswa->value)->where('study_program_id', $p->id)->count();
        $row = ['prodiId' => $p->id, 'code' => $p->code, 'name' => $p->name, 'students' => $students];
        if (! $period) {
            return $row + ['krs' => null, 'classes' => null, 'grades' => null, 'attendance' => null];
        }

        // KRS mahasiswa prodi ini pada periode.
        $krs = Krs::where('period_id', $period->id)->whereIn('student_id', User::where('study_program_id', $p->id)->select('id'))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $krsTotal = (int) $krs->sum();
        $krsOut = ['total' => $krsTotal] + collect(Krs::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($krs[$s] ?? 0)])->all();
        $krsSuppressed = $masking && $krsTotal > 0 && $krsTotal < self::MIN_GROUP;

        // Kelas prodi ini (lewat mata kuliah) pada periode.
        $classes = ClassOffering::where('period_id', $period->id)->whereIn('course_id', DB::table('courses')->where('study_program_id', $p->id)->select('id'))->get();
        $quota = (int) $classes->sum('quota');
        $filled = (int) $classes->sum('filled');

        return $row + [
            'krs' => $krsSuppressed ? ['total' => null, 'suppressed' => true] : $krsOut,
            'classes' => [
                'total' => $classes->count(), 'quota' => $quota, 'filled' => $filled,
                'fillRate' => $quota === 0 ? null : round($filled / $quota * 100, 1),
            ],
            'grades' => $this->gradeStats($classes, $masking),
            'attendance' => $this->attendanceStats($classes, $masking),
        ];
    }

    private function gradeStats($classes, bool $masking): array
    {
        $locked = $classes->filter(fn (ClassOffering $c) => $c->grades_locked_at !== null);
        $grades = DB::table('class_grades')->whereIn('class_id', $locked->pluck('id'))->get(['letter', 'final_score', 'points']);
        $n = $grades->count();
        $out = ['classes' => $classes->count(), 'lockedClasses' => $locked->count(), 'students' => $n];
        if ($n === 0) {
            return $out + ['suppressed' => false, 'average' => null, 'passRate' => null, 'distribution' => null];
        }
        if ($masking && $n < self::MIN_GROUP) {
            return $out + ['suppressed' => true, 'average' => null, 'passRate' => null, 'distribution' => null];
        }
        $dist = array_fill_keys(['A', 'AB', 'B', 'BC', 'C', 'D', 'E'], 0);
        foreach ($grades as $g) {
            $dist[$g->letter] = ($dist[$g->letter] ?? 0) + 1;
        }

        return $out + [
            'suppressed' => false,
            'average' => round($grades->avg('final_score'), 2),
            'passRate' => round($grades->filter(fn ($g) => (float) $g->points >= GradeScale::PASS_POINTS)->count() / $n * 100, 1),
            'distribution' => $dist,
        ];
    }

    private function attendanceStats($classes, bool $masking): array
    {
        $participants = 0;
        $eligible = 0;
        $measured = 0;
        foreach ($classes as $class) {
            $meetings = ClassMeeting::where('class_id', $class->id)->get();
            $ids = AttendanceStats::participantIds($class);
            foreach (AttendanceStats::summarize($meetings, $ids) as $s) {
                $participants++;
                if ($s['eligible'] !== null) {
                    $measured++;
                    $eligible += $s['eligible'] ? 1 : 0;
                }
            }
        }
        $out = ['participants' => $participants, 'measured' => $measured];
        if ($measured === 0 || ($masking && $measured < self::MIN_GROUP)) {
            return $out + ['suppressed' => $masking && $measured > 0, 'eligible' => null, 'notEligible' => null, 'eligibleRate' => null, 'minPercent' => Attendance::MIN_PERCENT];
        }

        return $out + ['suppressed' => false, 'eligible' => $eligible, 'notEligible' => $measured - $eligible, 'eligibleRate' => round($eligible / $measured * 100, 1), 'minPercent' => Attendance::MIN_PERCENT];
    }

    /** Jumlah mentah saja yang dijumlah lintas prodi; angka yang disamarkan tidak ikut. */
    private function totals(array $rows): array
    {
        return [
            'students' => array_sum(array_column($rows, 'students')),
            'classes' => array_sum(array_map(fn ($r) => $r['classes']['total'] ?? 0, $rows)),
            'quota' => array_sum(array_map(fn ($r) => $r['classes']['quota'] ?? 0, $rows)),
            'filled' => array_sum(array_map(fn ($r) => $r['classes']['filled'] ?? 0, $rows)),
        ];
    }
}
