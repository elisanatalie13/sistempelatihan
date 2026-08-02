<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('upload_files', function (Blueprint $table) {
            $table->foreign('karyawan_id')
                ->references('id')->on('karyawan')
                ->restrictOnDelete(); // ✅ ganti dari nullOnDelete
        });
    }

    public function down(): void
    {
        Schema::table('upload_files', function (Blueprint $table) {
            $table->dropForeign(['karyawan_id']);
        });
    }
};