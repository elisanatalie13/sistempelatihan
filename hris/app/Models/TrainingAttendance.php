<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingAttendance extends Model
{
    protected $table = 'training_attendance';

    protected $fillable = [
        'training_instruction_id', // ✅ TAMBAHAN
        'kelompok',
        'tempat',
        'tanggal',
        'waktu_dari',
        'waktu_sampai',
        'topik',
        'instruktur',
         'instruktur_jabatan', 
         
        'jabatan',
        'remarks',
        'participants',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'participants' => 'array',
    ];

    // ✅ TAMBAHAN
    public function trainingInstruction()
    {
        return $this->belongsTo(TrainingInstruction::class, 'training_instruction_id');
    }
}