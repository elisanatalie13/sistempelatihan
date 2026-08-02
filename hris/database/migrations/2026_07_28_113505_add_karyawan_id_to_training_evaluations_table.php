<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('training_evaluations', function (Blueprint $table) {
            $table->foreignId('penilai_karyawan_id')
                ->nullable()
                ->after('penilai_nik')
                ->constrained('karyawan')
                ->nullOnDelete();

            $table->foreignId('peserta_karyawan_id')
                ->nullable()
                ->after('peserta_nik')
                ->constrained('karyawan')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('training_evaluations', function (Blueprint $table) {
            $table->dropForeign(['penilai_karyawan_id']);
            $table->dropColumn('penilai_karyawan_id');
            $table->dropForeign(['peserta_karyawan_id']);
            $table->dropColumn('peserta_karyawan_id');
        });
    }
};