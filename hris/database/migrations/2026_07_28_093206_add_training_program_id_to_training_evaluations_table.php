<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('training_evaluations', function (Blueprint $table) {
            $table->foreignId('training_program_id')
                ->nullable()
                ->after('id')
                ->constrained('training_program')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_evaluations', function (Blueprint $table) {
            $table->dropForeign(['training_program_id']);
            $table->dropColumn('training_program_id');
        });
    }
};