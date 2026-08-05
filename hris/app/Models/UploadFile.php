<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UploadFile extends Model
{
    protected $table = 'upload_files';

    protected $fillable = [
        'karyawan_id',
        'category',
        'nama_file',
        'file_path',
        'file_type',
        'file_size',
        'keterangan',
        'source_type', // ✅ baru: penanda asal data (training_record/training_attendance/training_evaluation)
        'source_id',   // ✅ baru: ID record asalnya
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relasi tetap bisa dipakai (walaupun no FK di DB)
    public function karyawan()
    {
        return $this->belongsTo(\App\Models\Karyawan::class, 'karyawan_id');
    }
}
