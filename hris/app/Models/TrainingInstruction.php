<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Karyawan; // ✅ TAMBAHAN

class TrainingInstruction extends Model
{
    protected $table = 'training_instruction';
    protected $guarded = ['id'];
    protected $fillable = [
        'training_program_id',
        'instruktur_karyawan_id',
        'kelompok',
        'tempat',
        'tanggal',
        'waktu_dari',
        'waktu_sampai',
        'judul_pelatihan',
        'tujuan',
        'instruktur',
        'dipersiapkan_oleh',
        'disetujui_oleh',
        'participants',
        'equipment',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'participants' => 'array',
        'equipment' => 'array',
    ];

    public function trainingProgram()
    {
        return $this->belongsTo(TrainingProgram::class, 'training_program_id');
    }

    // ✅ TAMBAHAN: relasi instruktur ke tabel karyawan
    public function instrukturKaryawan()
{
    return $this->belongsTo(Karyawan::class, 'instruktur_karyawan_id');
}

    // ✅ TAMBAHAN: relasi many-to-many peserta ke tabel karyawan (lewat pivot)
    public function pesertaKaryawan()
    {
        return $this->belongsToMany(Karyawan::class, 'training_instruction_karyawan', 'training_instruction_id', 'karyawan_id');
    }
}