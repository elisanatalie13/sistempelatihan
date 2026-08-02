<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\TrainingRecord;
use App\Models\Karyawan;

class BackfillKaryawanId extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:backfill-karyawan-id';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Backfill karyawan_id di training_records berdasarkan kecocokan id_no vs nik';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $records = TrainingRecord::whereNull('karyawan_id')->get();

        $this->info("Total record yang perlu diproses: " . $records->count());
        $this->newLine();

        $success = 0;
        $notFound = 0;
        $failed = 0;

        // withoutEvents mematikan sementara semua observer/listener
        // (termasuk audit trail) selama proses backfill ini berjalan
        TrainingRecord::withoutEvents(function () use ($records, &$success, &$notFound, &$failed) {
            foreach ($records as $record) {
                try {
                    $karyawan = Karyawan::where('nik', $record->id_no)->first();

                    if ($karyawan) {
                        $record->karyawan_id = $karyawan->id;
                        $record->save();

                        $this->info("✅ Updated: {$record->nama_karyawan} (id_no: {$record->id_no} -> karyawan_id: {$karyawan->id})");
                        $success++;
                    } else {
                        $this->error("❌ Not found: {$record->nama_karyawan} (id_no: {$record->id_no})");
                        $notFound++;
                    }
                } catch (\Exception $e) {
                    $this->error("⚠️ Gagal proses {$record->nama_karyawan}: " . $e->getMessage());
                    $failed++;
                }
            }
        });

        $this->newLine();
        $this->info("=== SELESAI ===");
        $this->info("Berhasil di-update: {$success}");
        $this->warn("Tidak ketemu NIK-nya: {$notFound}");
        $this->warn("Gagal karena error lain: {$failed}");
    }
}