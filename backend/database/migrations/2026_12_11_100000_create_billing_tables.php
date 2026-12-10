<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tarif: komponen biaya per program studi per periode. Nominal rupiah bulat (bigint).
        Schema::create('billing_rates', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('study_program_id')->constrained('study_programs')->restrictOnDelete();
            $table->foreignUlid('period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->unique(['study_program_id', 'period_id', 'name']);
        });

        // Tagihan: satu aktif per mahasiswa per periode. Status: draf, terbit, dibatalkan.
        // Total disalin dari komponen saat dibuat; status bayar dihitung dari pembayaran, tidak disimpan.
        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->string('status', 15)->default('draf');
            $table->unsignedBigInteger('total');
            $table->timestamp('issued_at')->nullable();
            $table->foreignUlid('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUlid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['period_id', 'status']);
            $table->index('student_id');
        });

        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_check CHECK (status IN ('draf','terbit','dibatalkan') AND total > 0)");
        // Satu tagihan aktif (bukan dibatalkan) per mahasiswa per periode; yang dibatalkan boleh diterbitkan ulang.
        DB::statement("CREATE UNIQUE INDEX invoices_one_active_per_student_period ON invoices (student_id, period_id) WHERE status <> 'dibatalkan'");

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('amount');
        });

        DB::statement('ALTER TABLE invoice_items ADD CONSTRAINT invoice_items_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE billing_rates ADD CONSTRAINT billing_rates_amount_check CHECK (amount > 0)');

        // Pembayaran tidak pernah dihapus atau diubah: salah catat dikoreksi dengan entri pembalikan.
        // kind bayar: menambah terbayar; kind pembalikan: mengurangi, menunjuk pembayaran yang dibalik (sekali saja).
        Schema::create('payments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->string('kind', 12)->default('bayar');
            $table->unsignedBigInteger('amount');
            $table->date('paid_at');
            $table->string('method', 30);
            $table->string('reference', 100)->unique();
            $table->string('note', 500)->nullable();
            $table->ulid('reverses_id')->nullable()->unique();
            $table->foreignUlid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('invoice_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreign('reverses_id')->references('id')->on('payments')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_check CHECK (kind IN ('bayar','pembalikan') AND amount > 0 AND ((kind = 'pembalikan') = (reverses_id IS NOT NULL)))");

        // Dispensasi KRS: Staf Keuangan mengizinkan mahasiswa mengajukan KRS walau tagihan periode belum lunas.
        Schema::create('billing_waivers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignUlid('period_id')->constrained('academic_periods')->restrictOnDelete();
            $table->string('reason', 500);
            $table->foreignUlid('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_waivers');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('billing_rates');
    }
};
