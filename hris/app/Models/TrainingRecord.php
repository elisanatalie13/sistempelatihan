<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrainingRecord extends Model
{
    protected $table = 'training_records';

    protected $fillable = [
        'kelompok',
        'nama_karyawan',
        'id_no',
        'karyawan_id',
        'position',
        'department',
        'training_details',
    ];

    protected $casts = [
        'training_details' => 'array',
    ];

    public function karyawan()
    {
        return $this->belongsTo(\App\Models\Karyawan::class, 'karyawan_id');
    }

    public function trainingPrograms()
    {
        return $this->belongsToMany(
            \App\Models\TrainingProgram::class,
            'training_record_program',
            'training_record_id',
            'training_program_id'
        );
    }
}