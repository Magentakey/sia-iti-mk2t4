<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Models\Attendance;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\ExamSession;
use App\Support\ApiResponse;
use App\Support\AttendanceStats;
use App\Support\BillingRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Kartu ujian UTS atau UAS. Layak per mata kuliah bila kehadiran minimal batas presensi (kelas tanpa pertemuan
 * selesai belum bisa dinilai sehingga tidak menghalangi); seluruh kartu tertahan bila tagihan periode belum lunas
 * dan tanpa dispensasi. Dihitung server dari presensi dan tagihan, bukan dari kiriman klien (T-01). Tiap kelas memuat
 * jadwal ujiannya (tanggal, jam, ruang, pengawas) dari ExamSession; kelas tanpa jadwal tetap tampil dan diurut paling akhir.
 */
class ExamCardController extends Controller
{
    public function mine(Request $request): JsonResponse
    {
        $input = $request->validate(['kind' => ['required', Rule::in(['uts', 'uas'])]]);
        $student = $request->user();
        $period = AcademicPeriod::where('status', 'aktif')->first();
        if ($period === null) {
            return ApiResponse::success(['period' => null, 'printable' => false, 'classes' => []]);
        }

        $classes = ClassOffering::with('course')->where('period_id', $period->id)
            ->whereIn('id', DB::table('krs_items')->join('krs', 'krs.id', '=', 'krs_items.krs_id')
                ->where('krs.student_id', $student->id)->where('krs.status', 'disetujui')->select('krs_items.class_id'))
            ->get()->sortBy(fn ($c) => $c->course?->code)->values();

        $sessions = ExamSession::with(['room', 'proctor'])->where('kind', $input['kind'])->whereIn('class_id', $classes->pluck('id'))->get()->keyBy('class_id');
        $rows = $classes->map(function (ClassOffering $c) use ($student, $sessions) {
            $stat = AttendanceStats::summarize(ClassMeeting::where('class_id', $c->id)->get(), [$student->id])[$student->id];

            return [
                'classId' => $c->id, 'courseCode' => $c->course?->code, 'courseName' => $c->course?->name, 'className' => $c->name,
                'credits' => (int) $c->course?->credits, 'attendancePercent' => $stat['percent'],
                'eligible' => $stat['percent'] === null || $stat['percent'] >= Attendance::MIN_PERCENT,
                'session' => $sessions->get($c->id)?->toPayload(),
            ];
        })->sortBy(fn ($r) => [$r['session'] === null ? 1 : 0, $r['session']['date'] ?? '', $r['session']['startTime'] ?? '', $r['courseCode']])->values()->all();

        $blocked = BillingRules::blocksKrs($student, $period);
        $eligible = array_values(array_filter($rows, fn ($r) => $r['eligible']));

        return ApiResponse::success([
            'kind' => $input['kind'],
            'cardNumber' => strtoupper($input['kind']).'-'.preg_replace('/\D/', '', (string) $period->academic_year).($period->semester === 'genap' ? '2' : '1').'-'.($student->identity_number ?? $student->username),
            'period' => ['id' => $period->id, 'label' => "{$period->academic_year} {$period->semester}"],
            'student' => ['name' => $student->name, 'identity' => $student->identity_number],
            'minPercent' => Attendance::MIN_PERCENT,
            'blockedByBilling' => $blocked,
            'scheduledCount' => count(array_filter($rows, fn ($r) => $r['session'] !== null)),
            'printable' => ! $blocked && $eligible !== [],
            'classes' => $rows,
        ]);
    }
}
