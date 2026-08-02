<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('role_permissions')->insert([
            [
                'role' => 'HRD Training Batam',
                'can_create' => true,
                'can_read' => true,
                'can_update' => true,
                'can_delete' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'role' => 'HRD Asisten Manajer Jakarta',
                'can_create' => true,
                'can_read' => true,
                'can_update' => true,
                'can_delete' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'role' => 'HRD Supervisor Jakarta',
                'can_create' => true,
                'can_read' => true,
                'can_update' => false,
                'can_delete' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('role_permissions')->whereIn('role', [
            'HRD Training Batam',
            'HRD Asisten Manajer Jakarta',
            'HRD Supervisor Jakarta',
        ])->delete();
    }
};