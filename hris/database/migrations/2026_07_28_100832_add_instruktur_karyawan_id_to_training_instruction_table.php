<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('training_instruction', function (Blueprint $table) {
            $table->foreignId('instruktur_karyawan_id')
                ->nullable()
                ->after('instruktur')
                ->constrained('karyawan')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_instruction', function (Blueprint $table) {
            $table->dropForeign(['instruktur_karyawan_id']);
            $table->dropColumn('instruktur_karyawan_id');
        });
    }
};