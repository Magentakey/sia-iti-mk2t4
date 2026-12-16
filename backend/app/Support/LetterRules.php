<?php

namespace App\Support;

use App\Models\AcademicPeriod;
use App\Models\Krs;
use App\Models\LetterRequest;
use App\Models\LetterType;
use App\Models\StudyProgram;
use App\Models\User;
use Carbon\Carbon;

/**
 * Aturan surat yang dihitung server: kelayakan mahasiswa per jenis, isian tambahan, dan isi surat untuk dicetak.
 * Isi surat dibekukan saat diterbitkan (`letter_requests.content`) sehingga cetak ulang tidak berubah.
 */
class LetterRules
{
    /** Alasan mahasiswa belum boleh mendapat jenis surat ini, atau null bila boleh. */
    public static function ineligibleReason(User $student, string $type): ?string
    {
        if ($student->status !== 'aktif') {
            return 'Akun tidak aktif.';
        }

        if ($type === LetterType::AKTIF_KULIAH) {
            $period = AcademicPeriod::where('status', 'aktif')->first();
            if ($period === null) {
                return 'Belum ada periode akademik aktif.';
            }
            if (StudentStatus::onLeave($student, $period)) {
                return 'Anda sedang cuti akademik pada periode ini.';
            }
            if (! Krs::where('student_id', $student->id)->where('period_id', $period->id)->where('status', Krs::DISETUJUI)->exists()) {
                return 'KRS periode aktif belum disetujui.';
            }
        }

        if ($type === LetterType::KETERANGAN_NILAI) {
            if (Transcript::gpa($student->id) === null) {
                return 'Belum ada nilai yang tercatat.';
            }
            if (Transcript::pendingEvaluations($student->id) !== []) {
                return 'Isi kuesioner EDOM yang tertunda terlebih dahulu.';
            }
        }

        return null;
    }

    /** Aturan validasi isian tambahan (`details.*`) per jenis. */
    public static function detailRules(string $type): array
    {
        if ($type === LetterType::PENGANTAR_MAGANG) {
            return [
                'details' => ['required', 'array'],
                'details.institution' => ['required', 'string', 'min:3', 'max:150'],
                'details.address' => ['nullable', 'string', 'max:200'],
                'details.startDate' => ['required', 'date_format:Y-m-d'],
                'details.endDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:details.startDate'],
            ];
        }

        return [];
    }

    /** Hanya kunci yang dikenal yang disimpan, supaya isian liar tidak masuk ke surat. */
    public static function cleanDetails(string $type, array $details): ?array
    {
        if ($type === LetterType::PENGANTAR_MAGANG) {
            $out = array_intersect_key($details, array_flip(['institution', 'address', 'startDate', 'endDate']));

            return array_map(fn ($v) => is_string($v) ? trim($v) : $v, $out);
        }

        return null;
    }

    /** Isi surat untuk dicetak: kop, identitas, paragraf, tabel (bila ada), dan penutup. */
    public static function build(LetterRequest $l): array
    {
        $student = $l->student ?? User::findOrFail($l->student_id);
        $label = LetterType::where('code', $l->type)->value('label') ?? $l->type;
        $program = $student->study_program_id ? StudyProgram::whereKey($student->study_program_id)->value('name') : null;
        $period = AcademicPeriod::where('status', 'aktif')->first();
        $fields = [
            ['Nama', $student->name],
            ['NIM', $student->identity_number ?? '-'],
            ['Program studi', $program ?? '-'],
            ['Angkatan', $student->entry_year ? (string) $student->entry_year : '-'],
        ];
        $inst = config('letters.institution');
        $paragraphs = [];
        $table = null;
        $d = $l->details ?? [];

        switch ($l->type) {
            case LetterType::AKTIF_KULIAH:
                if ($period !== null) {
                    $sem = StudentSemester::for($student, $period);
                    $fields[] = ['Semester', $sem !== null ? (string) $sem : '-'];
                    $fields[] = ['Periode akademik', "{$period->academic_year} {$period->semester}"];
                    $paragraphs[] = "Adalah benar mahasiswa aktif pada {$inst} untuk periode akademik {$period->academic_year} semester {$period->semester}.";
                }
                break;
            case LetterType::KELAKUAN_BAIK:
                $paragraphs[] = "Berdasarkan catatan {$inst}, mahasiswa tersebut tidak memiliki catatan pelanggaran tata tertib kampus hingga surat ini dibuat.";
                break;
            case LetterType::PENGANTAR_MAGANG:
                $paragraphs[] = 'Mahasiswa tersebut mengajukan magang atau kerja praktik pada:';
                $fields[] = ['Instansi tujuan', $d['institution'] ?? '-'];
                if (! empty($d['address'])) {
                    $fields[] = ['Alamat instansi', $d['address']];
                }
                $fields[] = ['Rencana pelaksanaan', self::dateRange($d['startDate'] ?? null, $d['endDate'] ?? null)];
                $paragraphs[] = 'Kami mohon kesediaan pihak instansi untuk menerima mahasiswa tersebut.';
                break;
            case LetterType::KETERANGAN_NILAI:
                $t = Transcript::for($student);
                $fields[] = ['IPK', $t['gpa'] === null ? '-' : number_format((float) $t['gpa'], 2, ',', '.')];
                $fields[] = ['SKS lulus', (string) $t['passedCredits']];
                $paragraphs[] = 'Nilai terbaik mahasiswa tersebut pada setiap mata kuliah adalah sebagai berikut:';
                $table = [
                    'columns' => ['No', 'Kode', 'Mata kuliah', 'SKS', 'Nilai'],
                    'rows' => array_map(fn ($r, $i) => [(string) ($i + 1), $r['courseCode'], $r['courseName'], (string) $r['credits'], $r['letter']], $t['transcript'], array_keys($t['transcript'])),
                ];
                break;
        }

        return [
            'institution' => $inst,
            'office' => config('letters.office'),
            'title' => mb_strtoupper($label),
            'intro' => 'Yang bertanda tangan di bawah ini, '.config('letters.signer_title').", {$inst}, menerangkan bahwa:",
            'fields' => $fields,
            'paragraphs' => $paragraphs,
            'table' => $table,
            'purpose' => $l->purpose,
            'closing' => 'Demikian surat ini dibuat untuk dipergunakan sebagaimana mestinya.',
            'signerTitle' => config('letters.signer_title'),
            'signerName' => config('letters.signer_name') ?: null,
            'city' => config('letters.city') ?: null,
        ];
    }

    private static function dateRange(?string $from, ?string $to): string
    {
        $fmt = fn (?string $d) => $d ? Carbon::parse($d)->locale('id')->translatedFormat('j F Y') : '-';

        return $fmt($from).' sampai '.$fmt($to);
    }
}
