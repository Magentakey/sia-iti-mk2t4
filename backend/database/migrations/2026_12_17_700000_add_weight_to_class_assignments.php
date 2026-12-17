<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_assignments', function (Blueprint $table) {
            $table->unsignedTinyInteger('weight')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('class_assignments', function (Blueprint $table) {
            $table->dropColumn('weight');
        });
    }
};
