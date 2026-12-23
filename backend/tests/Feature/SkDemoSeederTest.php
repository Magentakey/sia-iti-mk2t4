<?php

namespace Tests\Feature;

use App\Models\AdvisorAssignment;
use App\Models\StudyProgram;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_versi_2_mengisi_akun_demo_dan_dosen_pa_menurut_nim(): void
    {
        config(['academic.seed_version' => 2]);
        $this->app->detectEnvironment(fn () => 'local');
        $this->seed(DatabaseSeeder::class);

        $advisor = fn (string $student) => AdvisorAssignment::where('student_id', User::where('username', $student)->value('id'))->value('lecturer_id');
        $this->assertSame(User::where('username', 'dosen01')->value('id'), $advisor('mahasiswa03'));
        $this->assertSame(User::where('username', 'dosen02')->value('id'), $advisor('mahasiswa04'));
        $this->assertSame(User::where('username', 'kaprodi')->value('id'), StudyProgram::where('code', 'TI')->value('head_id'));
        $this->assertDatabaseHas('users', ['username' => 'stafprodi02']);
        $this->assertDatabaseCount('announcements', 2);
        foreach (['prodiSI', 'prodiTK', 'mhsmn01', 'dosen03', 'dosen08'] as $username) {
            $this->assertDatabaseHas('users', ['username' => $username]);
        }
        $heads = StudyProgram::whereNotNull('head_id')->pluck('head_id');
        $this->assertSame(0, AdvisorAssignment::whereNull('ended_at')->whereIn('lecturer_id', $heads)->count());
        foreach (config('demo.accounts_v2') as $username) {
            $this->assertDatabaseHas('users', ['username' => $username]);
        }
        $this->assertSame(User::where('username', 'kaprodiSI')->value('id'), StudyProgram::where('code', 'SI')->value('head_id'));
        $tk = User::where('username', 'mhstk02')->value('id');
        foreach (['student_activities', 'letter_requests', 'final_projects', 'class_grades'] as $table) {
            $this->assertDatabaseHas($table, ['student_id' => $tk]);
        }
        foreach (['class_schedules', 'class_meetings', 'krs_items', 'class_grades', 'attendances', 'class_assignments', 'exam_sessions'] as $table) {
            $this->assertDatabaseHas($table, []);
        }
    }
}
