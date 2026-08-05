<?php

namespace App\Services;

use App\Models\TrainingRecord;
use App\Models\TrainingEvaluation;
use App\Models\TrainingProgram;
use App\Models\TrainingInstruction;
use App\Models\Karyawan;

class TrainingRecordSyncService
{
    /**
     * Sinkronkan Training Evaluation ke Training Record karyawan terkait.
     * Dipanggil setiap kali Training Evaluation dibuat/diupdate.
     */
    public function syncFromEvaluation(TrainingEvaluation $evaluation)
    {
        try {
            if (!$evaluation->peserta_karyawan_id) {
                \Log::warning("TrainingRecordSyncService: peserta_karyawan_id kosong untuk evaluation #{$evaluation->id}");
                return;
            }

            if (!$evaluation->training_program_id) {
                \Log::warning("TrainingRecordSyncService: training_program_id kosong untuk evaluation #{$evaluation->id}, skip sync ke Training Record");
                return;
            }

            $karyawan = Karyawan::find($evaluation->peserta_karyawan_id);
            if (!$karyawan) return;

            $program = TrainingProgram::find($evaluation->training_program_id);
            if (!$program) return;

            // --- Hitung no_training (row_number per tahun), sama seperti logic di TrainingRecordController@index ---
            $allPrograms = TrainingProgram::orderBy('id', 'asc')->orderBy('training_title', 'asc')->get();
            $rowNumberMap = [];
            $yearCounts = [];
            foreach ($allPrograms as $item) {
                $year = date('Y', strtotime($item->training_date));
                $yearCounts[$year] = ($yearCounts[$year] ?? 0) + 1;
                $rowNumberMap[$item->id] = $yearCounts[$year];
            }
            $noTraining = (string) ($rowNumberMap[$program->id] ?? $program->id);

            // --- Ambil instruktur dari training_instruction ---
            $instructure = TrainingInstruction::where('training_program_id', $program->id)->value('instruktur') ?? '';

            // --- Remarks dari type (INTERNAL/EKSTERNAL -> Internal/Eksternal) ---
            $remarks = $program->type ? ucfirst(strtolower($program->type)) : 'Internal';

            // --- Tanggal & description dari training_program ---
            $tanggal = $program->training_date ? date('Y-m-d', strtotime($program->training_date)) : now()->format('Y-m-d');
            $description = $program->training_title;

            // --- Cari atau buat Training Record untuk karyawan ini ---
            $record = TrainingRecord::where('karyawan_id', $karyawan->id)->first();

            if (!$record) {
                $record = TrainingRecord::create([
                    'kelompok' => 'PT. Pipa Mas Putih',
                    'nama_karyawan' => $karyawan->nama_karyawan,
                    'id_no' => $karyawan->nik,
                    'karyawan_id' => $karyawan->id,
                    'position' => $karyawan->jabatan,
                    'department' => $karyawan->department,
                    'training_details' => [],
                ]);
            }

            $details = $record->training_details ?? [];

            // --- Cari apakah program ini sudah pernah tercatat sebelumnya ---
            $existingIndex = null;
            foreach ($details as $index => $detail) {
                if (isset($detail['program_id']) && (int) $detail['program_id'] === (int) $program->id) {
                    $existingIndex = $index;
                    break;
                }
            }

            $newEntry = [
                'no_training' => $noTraining,
                'tanggal' => $tanggal,
                'description' => $description,
                'instructure' => $instructure,
                'remarks' => $remarks,
                'program_id' => $program->id,
            ];

            if ($existingIndex !== null) {
                // Update baris yang sudah ada (training diulang)
                $details[$existingIndex] = $newEntry;
            } else {
                // Tambah baris baru
                $details[] = $newEntry;
            }

            $record->training_details = array_values($details);
            $record->save();

            // Sync pivot training_program (tambahkan tanpa menghapus yang lain)
            $record->trainingPrograms()->syncWithoutDetaching([$program->id]);

            // Regenerate file PDF/Excel di Upload File juga, karena data record berubah
            app(AutoUploadFileService::class)->syncTrainingRecord($record);

        } catch (\Exception $e) {
            \Log::error("TrainingRecordSyncService gagal untuk evaluation #{$evaluation->id}: " . $e->getMessage());
        }
    }
}