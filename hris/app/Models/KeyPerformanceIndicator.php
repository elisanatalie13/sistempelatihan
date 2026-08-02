<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KeyPerformanceIndicator extends Model
{
    protected $table = 'key_performance_indicators';

    protected $fillable = [
        'tanggal_dari',
        'tanggal_sampai',
        'aktual',
        'plan',
        'hasil',
    ];

    protected $casts = [
        'tanggal_dari' => 'date',
        'tanggal_sampai' => 'date',
    ];

    // ✅ TAMBAHAN
    public function trainingPrograms()
    {
        return $this->belongsToMany(
            TrainingProgram::class,
            'key_performance_indicator_training_program',
            'key_performance_indicator_id',
            'training_program_id'
        );
    }
}
