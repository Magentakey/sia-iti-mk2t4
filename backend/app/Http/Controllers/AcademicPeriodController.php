<?php

namespace App\Http\Controllers;

use App\Models\AcademicPeriod;
use App\Support\ApiResponse;
use App\Support\Audit;
use App\Support\Listing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicPeriodController extends Controller
{
    private const SEMESTERS = ['ganjil', 'genap', 'pendek'];

    private const STATUSES = ['draft', 'aktif', 'selesai'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(Listing::rules() + ['status' => ['sometimes', Rule::in(self::STATUSES)]]);

        $page = AcademicPeriod::query()
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('academic_year')
            ->orderBy('semester')
            ->paginate(Listing::perPage($request));

        return Listing::respond($page, fn (AcademicPeriod $p) => $this->item($p));
    }

    public function show(string $id): JsonResponse
    {
        return ApiResponse::success($this->item(AcademicPeriod::findOrFail($id)));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['status'] ??= 'draft';

        $this->checkRules($data);

        $period = AcademicPeriod::create($data);

        Audit::record('academic_period.create', actor: $request->user(), request: $request, objectType: 'academic_period', objectId: $period->id, new: $data);

        return ApiResponse::success($this->item($period), 'Periode akademik ditambahkan.', 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $period = AcademicPeriod::findOrFail($id);
        $data = $this->validated($request, true);

        $this->checkRules($data, $period);

        $old = $period->only(array_keys($data));
        $period->update($data);

        Audit::record('academic_period.update', actor: $request->user(), request: $request, objectType: 'academic_period', objectId: $period->id, old: $old, new: $period->only(array_keys($data)));

        return ApiResponse::success($this->item($period), 'Periode akademik diperbarui.');
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $window = ['sometimes', 'nullable', 'date'];

        $input = $request->validate([
            'academicYear' => [$required, 'string', 'regex:/^\d{4}\/\d{4}$/'],
            'semester' => [$required, Rule::in(self::SEMESTERS)],
            'status' => ['sometimes', Rule::in(self::STATUSES)],
            'krsOpenAt' => $window, 'krsCloseAt' => $window,
            'krsChangeOpenAt' => $window, 'krsChangeCloseAt' => $window,
            'classStartAt' => $window, 'classEndAt' => $window,
            'gradeOpenAt' => $window, 'gradeCloseAt' => $window,
        ]);

        $data = [];
        foreach ($input as $key => $value) {
            $column = Str::snake($key);
            $data[$column] = $value === null || ! str_ends_with($column, '_at') ? $value : $this->normalizeTime($column, $value);
        }

        return $data;
    }

    /**
     * Jendela KRS dan input nilai adalah titik waktu: offset dari klien (misalnya +07:00) diubah ke UTC sebelum
     * disimpan, karena kolomnya tanpa zona. Tanpa offset dianggap UTC. Rentang perkuliahan hanya tanggal kalender,
     * jadi diambil tanggalnya apa adanya supaya tidak bergeser sehari.
     */
    private function normalizeTime(string $column, string $value): string
    {
        $at = Carbon::parse($value);

        return str_starts_with($column, 'class_') ? $at->toDateString() : $at->utc()->format('Y-m-d H:i:s');
    }

    /** Aturan lintas-field: tahun berurutan, jendela waktu, unik, dan satu periode aktif. */
    private function checkRules(array $data, ?AcademicPeriod $current = null): void
    {
        $merged = array_merge($current?->getAttributes() ?? [], $data);
        $errors = [];

        $year = $merged['academic_year'];
        if ((int) substr($year, 5, 4) !== (int) substr($year, 0, 4) + 1) {
            $errors['academicYear'] = 'Tahun akademik harus berurutan, misalnya 2026/2027.';
        }

        foreach (AcademicPeriod::WINDOWS as [$open, $close]) {
            if (! empty($merged[$open]) && ! empty($merged[$close]) && strtotime((string) $merged[$close]) <= strtotime((string) $merged[$open])) {
                $errors[Str::camel($close)] = 'Waktu tutup harus setelah waktu buka.';
            }
        }

        $duplicate = AcademicPeriod::where('academic_year', $year)
            ->where('semester', $merged['semester'])
            ->when($current, fn ($q) => $q->where('id', '!=', $current->id))
            ->exists();
        if ($duplicate) {
            $errors['semester'] = 'Periode untuk tahun akademik dan semester ini sudah ada.';
        }

        if (($merged['status'] ?? 'draft') === 'aktif'
            && AcademicPeriod::where('status', 'aktif')->when($current, fn ($q) => $q->where('id', '!=', $current->id))->exists()) {
            $errors['status'] = 'Sudah ada periode aktif. Selesaikan periode tersebut terlebih dahulu.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function item(AcademicPeriod $p): array
    {
        $item = [
            'id' => $p->id,
            'academicYear' => $p->academic_year,
            'semester' => $p->semester,
            'status' => $p->status,
        ];

        foreach (array_merge(...AcademicPeriod::WINDOWS) as $column) {
            $item[Str::camel($column)] = $p->{$column}?->toIso8601String();
        }

        return $item;
    }
}
