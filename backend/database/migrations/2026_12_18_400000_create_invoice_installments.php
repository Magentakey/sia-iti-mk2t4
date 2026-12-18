<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rencana cicilan per tagihan (v1.53.0). Terbayar tetap dihitung dari pembayaran; cicilan hanya jadwal dan nominal.
        // Denda per cicilan dicatat sekali (fee_*) dan masuk tagihan sebagai komponen "Denda cicilan ke-N".
        Schema::create('invoice_installments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('seq');
            $table->date('due_date');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('fee_amount')->nullable();
            $table->timestamp('fee_applied_at')->nullable();
            $table->timestamps();
            $table->unique(['invoice_id', 'seq']);
        });
        DB::statement('ALTER TABLE invoice_installments ADD CONSTRAINT invoice_installments_amount_check CHECK (amount > 0 AND seq > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_installments');
    }
};
