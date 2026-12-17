<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = ['student_activities', 'support_activities'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('file_path')->nullable();
                $table->string('file_name', 150)->nullable();
                $table->string('file_mime', 100)->nullable();
                $table->unsignedInteger('file_size')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['file_path', 'file_name', 'file_mime', 'file_size']);
            });
        }
    }
};
