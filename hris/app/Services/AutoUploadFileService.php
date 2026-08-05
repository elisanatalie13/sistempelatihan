<?php

namespace App\Services;

use App\Models\UploadFile;
use App\Models\TrainingRecord;
use App\Models\TrainingAttendance;
use App\Models\TrainingEvaluation;
use App\Models\Karyawan;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PDF;

class AutoUploadFileService
{
    /**
     * Simpan/timpa satu entry file di upload_files
     */
    private function upsertFile($sourceType, $sourceId, $karyawanId, $category, $namaFile, $filePath, $fileType, $fileSize, $keterangan)
    {
        if (!$karyawanId) {
            \Log::warning("AutoUploadFileService: karyawan_id kosong, skip untuk {$sourceType} #{$sourceId}");
            return;
        }

        UploadFile::updateOrCreate(
            [
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'karyawan_id' => $karyawanId,
                'category' => $category,
                'file_type' => $fileType,
            ],
            [
                'nama_file' => $namaFile,
                'file_path' => $filePath,
                'file_size' => $fileSize,
                'keterangan' => $keterangan,
            ]
        );
    }

    /**
     * Hapus semua file auto-generated milik satu source (dipanggil saat data induk dihapus)
     */
    public function removeGenerated($sourceType, $sourceId)
    {
        $files = UploadFile::where('source_type', $sourceType)->where('source_id', $sourceId)->get();
        foreach ($files as $file) {
            Storage::disk('public')->delete($file->file_path);
            $file->delete();
        }
    }

    // ==================== TRAINING RECORD ====================
    public function syncTrainingRecord(TrainingRecord $record)
    {
        try {
            if (!$record->karyawan_id) {
                \Log::warning("syncTrainingRecord: karyawan_id kosong untuk record #{$record->id}");
                return;
            }

            $karyawan = Karyawan::find($record->karyawan_id);
            if (!$karyawan) return;

            $folder = "uploads/training_record/{$karyawan->nik}";

            // --- PDF ---
            $trainingRecords = [];
            if (is_array($record->training_details)) {
                foreach ($record->training_details as $detail) {
                    $trainingRecords[] = [
                        'program_no' => $detail['no_training'] ?? '',
                        'date' => $detail['tanggal'] ?? '',
                        'title' => isset($detail['description']) ? explode(' - ', $detail['description'])[0] ?? '' : '',
                        'objective' => isset($detail['description']) ? explode(' - ', $detail['description'])[1] ?? $detail['description'] : '',
                        'instructor' => $detail['instructure'] ?? '',
                        'type' => $detail['remarks'] ?? '',
                    ];
                }
            }

            $pdfData = [
                'employee_name' => $record->nama_karyawan,
                'employee_id' => $record->id_no,
                'position' => $record->position,
                'department' => $record->department,
                'training_records' => $trainingRecords,
                'records_per_page' => 20,
                'total_records' => count($trainingRecords),
                'total_pages' => max(1, ceil(count($trainingRecords) / 20)),
                'page_no' => '1',
                'record' => $record,
            ];

            $pdfBinary = PDF::loadView('pdf.training-record', $pdfData)
                ->setPaper('a4', 'portrait')
                ->setOption('isRemoteEnabled', true)
                ->output();

            $pdfFilename = "Training-Record-{$record->id}.pdf";
            $pdfPath = "{$folder}/{$pdfFilename}";
            Storage::disk('public')->put($pdfPath, $pdfBinary);

            $this->upsertFile(
                TrainingRecord::class,
                $record->id,
                $record->karyawan_id,
                'training_record',
                $pdfFilename,
                $pdfPath,
                'application/pdf',
                strlen($pdfBinary) / 1024,
                'Auto-generated dari Training Record'
            );

            // --- Excel ---
            $excelFilename = "Training-Record-{$record->id}.xlsx";
            $excelPath = "{$folder}/{$excelFilename}";
            Excel::store(new \App\Exports\TrainingRecordExport($record), $excelPath, 'public');

            $this->upsertFile(
                TrainingRecord::class,
                $record->id,
                $record->karyawan_id,
                'training_record',
                $excelFilename,
                $excelPath,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                Storage::disk('public')->size($excelPath) / 1024,
                'Auto-generated dari Training Record'
            );
        } catch (\Exception $e) {
            \Log::error("syncTrainingRecord gagal untuk record #{$record->id}: " . $e->getMessage());
        }
    }

    // ==================== TRAINING EVALUATION ====================
    public function syncTrainingEvaluation(TrainingEvaluation $evaluation)
    {
        try {
            $karyawanId = $evaluation->peserta_karyawan_id;
            if (!$karyawanId) {
                \Log::warning("syncTrainingEvaluation: peserta_karyawan_id kosong untuk evaluation #{$evaluation->id}");
                return;
            }

            $karyawan = Karyawan::find($karyawanId);
            if (!$karyawan) return;

            $folder = "uploads/training_evaluation/{$karyawan->nik}";

            $calc = function ($values) {
                $slice = array_slice($values ?? [], 0, 5);
                $sum = array_sum(array_column($slice, 'nilai'));
                $count = count(array_filter($slice, fn($v) => $v['nilai'] > 0));
                return $count > 0 ? number_format($sum / $count, 2) : '0.00';
            };

            $pdfData = [
                'trainee_name' => $evaluation->nama_peserta ?? $evaluation->nama_penilai,
                'position' => $evaluation->jabatan_peserta ?? $evaluation->jabatan,
                'department' => $evaluation->departemen_peserta ?? $evaluation->departemen,
                'section' => $evaluation->seksi_peserta ?? $evaluation->seksi,
                'evaluation_date' => date('d/m/Y'),
                'training_title' => $evaluation->judul_pelatihan,
                'evaluator_name' => $evaluation->nama_penilai,
                'evaluator_department' => $evaluation->departemen,
                'evaluator_position' => $evaluation->jabatan,
                'before_questions' => $evaluation->before_training ? array_slice($evaluation->before_training, 0, 5) : [],
                'before_average' => $calc($evaluation->before_training),
                'after_questions' => $evaluation->after_training ? array_slice($evaluation->after_training, 0, 5) : [],
                'after_average' => $calc($evaluation->after_training),
                'need_retraining' => $evaluation->training_ulang,
                'notes' => $evaluation->komentar ?? '',
                'evaluator' => $evaluation->nama_penilai,
                'checked_by' => '',
                'location' => $karyawan->lok ?? '-',
            ];

            $pdfBinary = PDF::loadView('pdf.training-evaluation', $pdfData)
                ->setPaper('a4', 'portrait')
                ->output();

            $pdfFilename = "Training-Evaluation-{$evaluation->id}.pdf";
            $pdfPath = "{$folder}/{$pdfFilename}";
            Storage::disk('public')->put($pdfPath, $pdfBinary);

            $this->upsertFile(
                TrainingEvaluation::class,
                $evaluation->id,
                $karyawanId,
                'training_evaluation',
                $pdfFilename,
                $pdfPath,
                'application/pdf',
                strlen($pdfBinary) / 1024,
                'Auto-generated dari Training Evaluation'
            );

            $excelFilename = "Training-Evaluation-{$evaluation->id}.xlsx";
            $excelPath = "{$folder}/{$excelFilename}";
            Excel::store(new \App\Exports\TrainingEvaluationExport($evaluation), $excelPath, 'public');

            $this->upsertFile(
                TrainingEvaluation::class,
                $evaluation->id,
                $karyawanId,
                'training_evaluation',
                $excelFilename,
                $excelPath,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                Storage::disk('public')->size($excelPath) / 1024,
                'Auto-generated dari Training Evaluation'
            );
        } catch (\Exception $e) {
            \Log::error("syncTrainingEvaluation gagal untuk evaluation #{$evaluation->id}: " . $e->getMessage());
        }
    }

    // ==================== TRAINING ATTENDANCE ====================
    public function syncTrainingAttendance(TrainingAttendance $attendance)
    {
        try {
            $participantNames = $attendance->participants ?? [];
            if (empty($participantNames)) return;

            $pdfData = [
                'group' => $attendance->kelompok,
                'venue' => $attendance->tempat,
                'date' => date('d/m/Y', strtotime($attendance->tanggal)),
                'start_time' => date('H:i', strtotime($attendance->waktu_dari)),
                'end_time' => date('H:i', strtotime($attendance->waktu_sampai)),
                'topic' => $attendance->topik,
                'attendees' => $participantNames,
                'prepared_by' => $attendance->instruktur,
                'remarks' => $attendance->remarks ?? '',
            ];

            $pdfBinary = PDF::loadView('pdf.training-attendance', $pdfData)
                ->setPaper('a4', 'portrait')
                ->output();

            $excelTmpPath = "uploads/training_attendance/_shared/Training-Attendance-{$attendance->id}.xlsx";
            Excel::store(new \App\Exports\TrainingAttendanceExport($attendance), $excelTmpPath, 'public');
            $excelSize = Storage::disk('public')->size($excelTmpPath) / 1024;

            foreach ($participantNames as $name) {
                $karyawan = Karyawan::where('nama_karyawan', $name)->first();
                if (!$karyawan) {
                    \Log::warning("syncTrainingAttendance: nama peserta '{$name}' tidak ditemukan di tabel karyawan");
                    continue;
                }

                $folder = "uploads/training_attendance/{$karyawan->nik}";

                $pdfFilename = "Training-Attendance-{$attendance->id}.pdf";
                $pdfPath = "{$folder}/{$pdfFilename}";
                Storage::disk('public')->put($pdfPath, $pdfBinary);

                $this->upsertFile(
                    TrainingAttendance::class,
                    $attendance->id,
                    $karyawan->id,
                    'training_attendance',
                    $pdfFilename,
                    $pdfPath,
                    'application/pdf',
                    strlen($pdfBinary) / 1024,
                    'Auto-generated dari Training Attendance'
                );

                $excelFilename = "Training-Attendance-{$attendance->id}.xlsx";
                $excelPath = "{$folder}/{$excelFilename}";
                Storage::disk('public')->copy($excelTmpPath, $excelPath);

                $this->upsertFile(
                    TrainingAttendance::class,
                    $attendance->id,
                    $karyawan->id,
                    'training_attendance',
                    $excelFilename,
                    $excelPath,
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    $excelSize,
                    'Auto-generated dari Training Attendance'
                );
            }

            Storage::disk('public')->delete($excelTmpPath);
        } catch (\Exception $e) {
            \Log::error("syncTrainingAttendance gagal untuk attendance #{$attendance->id}: " . $e->getMessage());
        }
    }
}