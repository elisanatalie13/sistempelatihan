<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_record_program', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_record_id')->constrained('training_records')->cascadeOnDelete();
            $table->foreignId('training_program_id')->constrained('training_program')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_record_program');
    }
};