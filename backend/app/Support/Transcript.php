<?php

namespace App\Support;

use App\Models\GradeDeferral;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Riwayat nilai mahasiswa dari nilai akhir yang sudah dikunci (class_grades). Nilai yang belum dikunci tidak
 * pernah ikut dihitung. Mata kuliah yang diulang dihitung sekali dengan nilai terbaik untuk IPK dan SKS lulus;
 * IPS per periode memakai semua baris pada periode itu.
 */
class Transcript
{
    /** @return array<int, object> baris nilai terkunci beserta mata kuliah dan periode, urut periode lalu kode */
    private static function rows(string $studentId, bool $evaluatedOnly = false): array
    {
        return DB::table('class_grades as g')
            ->when($evaluatedOnly, fn ($q) => $q->whereNotIn('g.class_id', array_column(self::pendingEvaluations($studentId), 'classId')))
            ->join('class_offerings as c', 'c.id', '=', 'g.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->join('academic_periods as p', 'p.id', '=', 'c.period_id')
            ->where('g.student_id', $studentId)
            ->orderBy('p.academic_year')->orderBy('p.semester')->orderBy('k.code')
            ->get(['g.id as grade_id', 'g.class_id', 'g.final_score', 'g.letter', 'g.points', 'k.id as course_id', 'k.code', 'k.name', 'k.credits', 'c.name as class_name', 'p.id as period_id', 'p.academic_year', 'p.semester'])
            ->all();
    }

    /** Nilai terbaik per mata kuliah (course_id => bobot). */
    public static function bestPoints(string $studentId): array
    {
        $best = [];
        foreach (self::rows($studentId) as $r) {
            $best[$r->course_id] = max($best[$r->course_id] ?? 0.0, (float) $r->points);
        }

        return $best;
    }

    /** Id mata kuliah yang sudah lulus (bobot minimal PASS_POINTS). */
    public static function passedCourseIds(string $studentId): array
    {
        return array_keys(array_filter(self::bestPoints($studentId), fn ($p) => $p >= GradeScale::PASS_POINTS));
    }

    /** IPK dari nilai terbaik per mata kuliah; null bila belum punya nilai. */
    public static function gpa(string $studentId, bool $evaluatedOnly = false): ?float
    {
        $best = [];
        foreach (self::rows($studentId, $evaluatedOnly) as $r) {
            if (! isset($best[$r->course_id]) || (float) $r->points > $best[$r->course_id]['points']) {
                $best[$r->course_id] = ['points' => (float) $r->points, 'credits' => (int) $r->credits];
            }
        }
        $credits = array_sum(array_column($best, 'credits'));

        return $credits === 0 ? null : round(array_sum(array_map(fn ($b) => $b['points'] * $b['credits'], $best)) / $credits, 2);
    }

    /**
     * Riwayat nilai. Dengan $evaluatedOnly (tampilan mahasiswa sendiri) kelas periode berjalan yang kuesioner EDOM-nya
     * belum diisi tidak ikut dan disebut di `pendingEvaluations`. IPK pada tampilan itu dihitung dari yang terlihat saja
     * dan ditandai `gpaPartial`, supaya angka tidak membocorkan nilai yang masih tertahan.
     */
    public static function for(User|string $student, bool $evaluatedOnly = false): array
    {
        $id = $student instanceof User ? $student->id : $student;
        $rows = self::rows($id, $evaluatedOnly);

        $semesters = [];
        foreach ($rows as $r) {
            $semesters[$r->period_id] ??= ['periodId' => $r->period_id, 'label' => "{$r->academic_year} {$r->semester}", 'courses' => []];
            $semesters[$r->period_id]['courses'][] = [
                'classId' => $r->class_id, 'courseCode' => $r->code, 'courseName' => $r->name, 'className' => $r->class_name,
                'credits' => (int) $r->credits, 'finalScore' => (float) $r->final_score, 'letter' => $r->letter, 'points' => (float) $r->points,
            ];
        }
        // IPS memakai semua baris periode; IPK kumulatif sampai periode itu memakai nilai terbaik per mata kuliah.
        $bestSoFar = [];
        foreach ($semesters as &$s) {
            $credits = array_sum(array_column($s['courses'], 'credits'));
            $s['credits'] = $credits;
            $s['gpa'] = $credits === 0 ? null : round(array_sum(array_map(fn ($c) => $c['points'] * $c['credits'], $s['courses'])) / $credits, 2);
            foreach ($s['courses'] as $c) {
                $bestSoFar[$c['courseCode']] = max($bestSoFar[$c['courseCode']] ?? [-1.0, 0], [$c['points'], $c['credits']]);
            }
            $cum = array_sum(array_column($bestSoFar, 1));
            $s['cumulativeCredits'] = array_sum(array_map(fn ($b) => $b[0] >= GradeScale::PASS_POINTS ? $b[1] : 0, $bestSoFar));
            $s['cumulativeGpa'] = $cum === 0 ? null : round(array_sum(array_map(fn ($b) => $b[0] * $b[1], $bestSoFar)) / $cum, 2);
        }
        unset($s);

        // Transkrip: satu baris per mata kuliah dengan nilai terbaik; mengulang ditandai.
        $perCourse = [];
        foreach ($rows as $r) {
            $perCourse[$r->code]['attempts'] = ($perCourse[$r->code]['attempts'] ?? 0) + 1;
            if (! isset($perCourse[$r->code]['row']) || (float) $r->points > (float) $perCourse[$r->code]['row']->points) {
                $perCourse[$r->code]['row'] = $r;
            }
        }
        $transcript = array_values(array_map(fn ($x) => [
            'courseCode' => $x['row']->code, 'courseName' => $x['row']->name, 'credits' => (int) $x['row']->credits,
            'finalScore' => (float) $x['row']->final_score, 'letter' => $x['row']->letter, 'points' => (float) $x['row']->points,
            'period' => "{$x['row']->academic_year} {$x['row']->semester}", 'attempts' => $x['attempts'],
            'passed' => (float) $x['row']->points >= GradeScale::PASS_POINTS,
        ], $perCourse));
        usort($transcript, fn ($a, $b) => [$a['period'], $a['courseCode']] <=> [$b['period'], $b['courseCode']]);

        $best = self::bestPoints($id);
        $passedCredits = 0;
        $seen = [];
        foreach ($rows as $r) {
            if (! isset($seen[$r->course_id]) && ($best[$r->course_id] ?? 0) >= GradeScale::PASS_POINTS) {
                $passedCredits += (int) $r->credits;
                $seen[$r->course_id] = true;
            }
        }

        $out = ['gpa' => self::gpa($id, $evaluatedOnly), 'passedCredits' => $passedCredits, 'totalCredits' => array_sum(array_column($transcript, 'credits')), 'transcript' => $transcript, 'semesters' => array_values($semesters), 'deferred' => self::deferred($id)];
        if ($evaluatedOnly) {
            $pending = self::pendingEvaluations($id);
            $out += ['pendingEvaluations' => $pending, 'gpaPartial' => $pending !== []];
        }

        return $out;
    }

    /** Nilai tunda (T) yang belum dilengkapi: tidak masuk IPK sampai selesai. */
    public static function deferred(string $studentId): array
    {
        return GradeDeferral::with('offering.course')->where('student_id', $studentId)->whereNull('resolved_at')->orderBy('deadline_at')->get()
            ->map(fn (GradeDeferral $d) => [
                'classId' => $d->class_id, 'courseCode' => $d->offering?->course?->code, 'courseName' => $d->offering?->course?->name,
                'className' => $d->offering?->name, 'until' => $d->deadline_at->toIso8601String(),
            ])->all();
    }

    /** Kelas dengan nilai terkunci yang kuesioner EDOM-nya belum diisi mahasiswa (nilainya tertahan). Hanya kelas di KRS periode aktif yang disetujui. */
    public static function pendingEvaluations(string $studentId): array
    {
        return DB::table('class_grades as g')
            ->join('class_offerings as c', 'c.id', '=', 'g.class_id')
            ->join('courses as k', 'k.id', '=', 'c.course_id')
            ->join('academic_periods as p', 'p.id', '=', 'c.period_id')
            ->where('g.student_id', $studentId)
            ->whereIn('g.class_id', EvaluationRules::classIds($studentId))
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('evaluation_responses as e')->whereColumn('e.student_id', 'g.student_id')->whereColumn('e.class_id', 'g.class_id'))
            ->orderBy('p.academic_year')->orderBy('p.semester')->orderBy('k.code')
            ->get(['g.class_id', 'k.code', 'k.name', 'c.name as class_name'])
            ->map(fn ($r) => ['classId' => $r->class_id, 'courseCode' => $r->code, 'courseName' => $r->name, 'className' => $r->class_name])->all();
    }

    public static function visibleGpa(User $student): ?float
    {
        return self::gpa($student->id, true);
    }

    public static function visiblePassedCredits(User $student): int
    {
        return self::for($student, true)['passedCredits'];
    }
}
