<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_attendance', function (Blueprint $table) {
            $table->dropForeign(['training_instruction_id']);
        });

        Schema::table('training_attendance', function (Blueprint $table) {
            $table->foreign('training_instruction_id')
                ->references('id')->on('training_instruction')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_attendance', function (Blueprint $table) {
            $table->dropForeign(['training_instruction_id']);
        });

        Schema::table('training_attendance', function (Blueprint $table) {
            $table->foreign('training_instruction_id')
                ->references('id')->on('training_instruction')
                ->nullOnDelete();
        });
    }
};