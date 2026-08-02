<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('training_instruction_karyawan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_instruction_id')
                ->constrained('training_instruction')
                ->cascadeOnDelete();
            $table->foreignId('karyawan_id')
                ->constrained('karyawan')
                ->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_instruction_karyawan');
    }
};