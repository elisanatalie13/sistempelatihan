<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('training_attendance', function (Blueprint $table) {
            $table->foreignId('training_instruction_id')
                ->nullable()
                ->after('id')
                ->constrained('training_instruction')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_attendance', function (Blueprint $table) {
            $table->dropForeign(['training_instruction_id']);
            $table->dropColumn('training_instruction_id');
        });
    }
};