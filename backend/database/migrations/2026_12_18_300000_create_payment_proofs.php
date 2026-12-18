<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_proofs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignUlid('student_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('transferred_at');
            $table->string('sender_name', 100);
            $table->string('sender_bank', 50)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('file_path', 300);
            $table->string('file_name', 150);
            $table->string('file_mime', 100);
            $table->unsignedInteger('file_size');
            $table->string('status', 12)->default('menunggu');
            $table->text('decision_note')->nullable();
            $table->foreignUlid('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUlid('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->timestamps();
            $table->index(['invoice_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_proofs');
    }
};
