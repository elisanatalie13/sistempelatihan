<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('key_performance_indicator_training_program', function (Blueprint $table) {
            $table->id();
            $table->foreignId('key_performance_indicator_id')
                ->constrained('key_performance_indicators', 'id', 'kpi_id_fk') // ✅ nama custom pendek
                ->cascadeOnDelete();
            $table->foreignId('training_program_id')
                ->constrained('training_program', 'id', 'kpi_program_id_fk') // ✅ nama custom pendek
                ->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('key_performance_indicator_training_program');
    }
};