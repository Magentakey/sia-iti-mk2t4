<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Biodata lengkap. NIK disimpan terenkripsi; perubahan apa pun membatalkan status "valid".
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('birth_place', 80)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender', 1)->nullable();
            $table->string('religion', 30)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('province', 80)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->text('nik')->nullable();
            $table->string('mother_name', 120)->nullable();
            $table->string('father_name', 120)->nullable();
            $table->string('parent_phone', 30)->nullable();
            $table->string('guardian_name', 120)->nullable();
            $table->string('guardian_phone', 30)->nullable();
            $table->string('emergency_name', 120)->nullable();
            $table->string('emergency_phone', 30)->nullable();
            $table->string('school_name', 120)->nullable();
            $table->unsignedSmallInteger('school_year')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->foreignUlid('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE student_profiles ADD CONSTRAINT student_profiles_gender_check CHECK (gender IS NULL OR gender IN ('L','P'))");

        Schema::create('student_activities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 20);
            $table->string('title', 150);
            $table->string('level', 20);
            $table->string('role_name', 60);
            $table->date('activity_date');
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('points')->default(0);
            $table->string('status', 20)->default('diajukan');
            $table->string('note', 500)->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'status']);
        });
        DB::statement("ALTER TABLE student_activities ADD CONSTRAINT student_activities_status_check CHECK (status IN ('diajukan','disetujui','ditolak'))");
        // Poin hanya ada pada aktivitas yang disetujui.
        DB::statement("ALTER TABLE student_activities ADD CONSTRAINT student_activities_points_check CHECK (status = 'disetujui' OR points = 0)");

        Schema::create('support_activities', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 10);
            $table->string('title', 150);
            $table->string('institution', 150);
            $table->date('start_date');
            $table->date('end_date');
            $table->foreignUlid('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('diajukan');
            $table->string('note', 500)->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['student_id', 'type']);
            $table->index('supervisor_id');
        });
        DB::statement("ALTER TABLE support_activities ADD CONSTRAINT support_activities_type_check CHECK (type IN ('kkn','kp','pkl','pkm'))");
        DB::statement("ALTER TABLE support_activities ADD CONSTRAINT support_activities_status_check CHECK (status IN ('diajukan','disetujui','selesai','ditolak'))");
        DB::statement('ALTER TABLE support_activities ADD CONSTRAINT support_activities_dates_check CHECK (end_date >= start_date)');
        // Satu kegiatan berjalan per jenis per mahasiswa.
        DB::statement("CREATE UNIQUE INDEX support_activities_one_active ON support_activities (student_id, type) WHERE status IN ('diajukan','disetujui')");

        Schema::create('final_projects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('title', 250);
            $table->string('abstract', 2000);
            $table->string('status', 20)->default('diajukan');
            $table->timestamp('defense_at')->nullable();
            $table->string('defense_room', 60)->nullable();
            $table->decimal('final_score', 5, 2)->nullable();
            $table->string('final_letter', 2)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
        DB::statement("ALTER TABLE final_projects ADD CONSTRAINT final_projects_status_check CHECK (status IN ('diajukan','ditolak','disetujui','sidang_terjadwal','lulus','tidak_lulus'))");
        DB::statement('ALTER TABLE final_projects ADD CONSTRAINT final_projects_score_check CHECK (final_score IS NULL OR (final_score BETWEEN 0 AND 100))');

        Schema::create('final_project_staff', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('final_projects')->cascadeOnDelete();
            $table->foreignUlid('lecturer_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 20);
            $table->unique(['project_id', 'role']);
            $table->unique(['project_id', 'lecturer_id']);
            $table->index('lecturer_id');
        });
        DB::statement("ALTER TABLE final_project_staff ADD CONSTRAINT final_project_staff_role_check CHECK (role IN ('pembimbing_1','pembimbing_2','penguji_1','penguji_2'))");

        Schema::create('final_project_notes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('project_id')->constrained('final_projects')->cascadeOnDelete();
            $table->foreignUlid('author_id')->constrained('users')->restrictOnDelete();
            $table->string('body', 1500);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['project_id', 'created_at']);
        });

        Schema::create('graduation_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('diajukan');
            $table->json('snapshot');
            $table->string('note', 500)->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });
        DB::statement("ALTER TABLE graduation_requests ADD CONSTRAINT graduation_requests_status_check CHECK (status IN ('diajukan','disetujui','ditolak'))");
        DB::statement("CREATE UNIQUE INDEX graduation_requests_one_open ON graduation_requests (student_id) WHERE status IN ('diajukan','disetujui')");
    }

    public function down(): void
    {
        foreach (['graduation_requests', 'final_project_notes', 'final_project_staff', 'final_projects', 'support_activities', 'student_activities', 'student_profiles'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
