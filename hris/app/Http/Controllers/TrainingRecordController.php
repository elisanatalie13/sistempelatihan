<?php

namespace App\Http\Controllers;

use App\Models\TrainingRecord;
use App\Models\TrainingProgram;
use App\Models\TrainingInstruction;
use App\Models\Karyawan;
use App\Services\AutoUploadFileService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Http\JsonResponse;
use PDF;
use Maatwebsite\Excel\Facades\Excel;

class TrainingRecordController extends Controller
{
    public function index(Request $request)
{
    $query = TrainingRecord::query();

    if ($request->has('search') && $request->search) {
        $query->where(function ($q) use ($request) {
            $q->where('nama_karyawan', 'like', '%' . $request->search . '%')
                ->orWhere('kelompok', 'like', '%' . $request->search . '%')
                ->orWhereJsonContains('training_details->*.no_training', $request->search);
        });
    }

    if ($request->filled('department')) {
        $query->where('department', $request->department);
    }

    if ($request->filled('branch')) {
        $branch = $request->branch;
        $query->whereHas('karyawan', function ($q) use ($branch) {
            $q->where('lok', $branch);
        });
    }

    $records = $query->with('karyawan:id,nik,lok,department,jabatan')
        ->paginate($request->get('per_page', 10))
        ->withQueryString();

    // ✅ TAMBAHAN: Hitung row_number per tahun (sama seperti di TrainingProgramController)
    $allPrograms = TrainingProgram::orderBy('id', 'asc')
        ->orderBy('training_title', 'asc')
        ->get();

    $rowNumberMap = [];
    $yearCounts = [];

    foreach ($allPrograms as $item) {
        $year = date('Y', strtotime($item->training_date));
        $yearCounts[$year] = ($yearCounts[$year] ?? 0) + 1;
        $rowNumberMap[$item->id] = $yearCounts[$year];
    }

    // ✅ TAMBAHAN: Ambil instruktur dari training_instruction yang terhubung ke tiap program
    $instructionsByProgram = TrainingInstruction::whereNotNull('training_program_id')
        ->select('training_program_id', 'instruktur')
        ->get()
        ->groupBy('training_program_id')
        ->map(fn($group) => $group->first()->instruktur);

    // ✅ TAMBAHAN: Gabungkan training_title + row_number + instruktur jadi satu paket untuk dropdown
    $trainingPrograms = $allPrograms->map(function ($program) use ($rowNumberMap, $instructionsByProgram) {
        return [
            'id' => $program->id,
            'training_title' => $program->training_title,
            'training_date' => $program->training_date,
            'type' => $program->type,
            'row_number' => $rowNumberMap[$program->id] ?? $program->id,
            'instruktur' => $instructionsByProgram[$program->id] ?? '',
        ];
    });

    return Inertia::render('TrainingRecord', [
        'records' => $records,
        'filters' => [
            'search' => $request->search,
            'department' => $request->department,
            'branch' => $request->branch,
        ],
        'departments' => \App\Models\Karyawan::distinct()->pluck('department')->toArray(),
        'trainingPrograms' => $trainingPrograms, // ✅ UBAH: sudah termasuk row_number & instruktur
        'userRole' => auth()->user()->role,
    ]);
}

    public function store(Request $request)
    
    {
        // Log incoming data for debugging
        \Log::info('Training Record Store Request:', [
            'all' => $request->all(),
            'training_details' => $request->input('training_details'),
        ]);

        $validated = $request->validate([
    'kelompok' => 'required|string',
    'nama_karyawan' => 'required|string',
    'id_no' => 'required|string',
    'position' => 'required|string',
    'department' => 'required|string',
    'training_details' => 'required|array|min:1', // ✅ minimal 1 training detail
    'training_details.*.no_training' => 'required|string',   // ✅ wajib diisi
    'training_details.*.tanggal' => 'required|date',          // ✅ wajib diisi & harus tanggal valid
    'training_details.*.description' => 'required|string',    // ✅ wajib diisi
    'training_details.*.instructure' => 'required|string',    // ✅ wajib diisi
    'training_details.*.remarks' => 'nullable|string',
    'training_details.*.program_id' => 'nullable|integer',
], [
    'nama_karyawan.required' => 'Data tidak valid. Nama karyawan wajib diisi.',
    'id_no.required' => 'Data tidak valid. ID NO wajib diisi.',
    'position.required' => 'Data tidak valid. Position wajib diisi.',
    'department.required' => 'Data tidak valid. Department wajib diisi.',
    'training_details.required' => 'Data tidak valid. Minimal 1 training detail wajib ditambahkan.',
    'training_details.min' => 'Data tidak valid. Minimal 1 training detail wajib ditambahkan.',
    'training_details.*.no_training.required' => 'Data tidak valid. No Training wajib diisi.',
    'training_details.*.tanggal.required' => 'Data tidak valid. Tanggal wajib diisi.',
    'training_details.*.description.required' => 'Data tidak valid. Description wajib diisi.',
    'training_details.*.instructure.required' => 'Data tidak valid. Instructure wajib diisi.',
]);
         // ✅ TAMBAHAN: Cari karyawan berdasarkan id_no, lalu isi karyawan_id otomatis
    $karyawan = Karyawan::where('nik', $validated['id_no'])->first();
    $validated['karyawan_id'] = $karyawan?->id;

        \Log::info('Validated data:', $validated);

        $record = TrainingRecord::create($validated);

        // ✅ TAMBAHAN: sync training_program dari training_details ke pivot
$programIds = collect($validated['training_details'] ?? [])
    ->pluck('program_id')
    ->filter()
    ->unique();
$record->trainingPrograms()->sync($programIds);

        \Log::info('Created record:', [
            'id' => $record->id,
            'training_details' => $record->training_details,
        ]);

         // ✅ TAMBAHAN BARU: auto-generate file PDF & Excel dari Training Record
    app(AutoUploadFileService::class)->syncTrainingRecord($record);

        return back()->with('success', 'Training Record berhasil ditambahkan');
    }

    public function update(Request $request, TrainingRecord $trainingRecord)
    {
        $validated = $request->validate([
    'kelompok' => 'required|string',
    'nama_karyawan' => 'required|string',
    'id_no' => 'required|string',
    'position' => 'required|string',
    'department' => 'required|string',
    'training_details' => 'required|array|min:1', // ✅ minimal 1 training detail
    'training_details.*.no_training' => 'required|string',   // ✅ wajib diisi
    'training_details.*.tanggal' => 'required|date',          // ✅ wajib diisi & harus tanggal valid
    'training_details.*.description' => 'required|string',    // ✅ wajib diisi
    'training_details.*.instructure' => 'required|string',    // ✅ wajib diisi
    'training_details.*.remarks' => 'nullable|string',
    'training_details.*.program_id' => 'nullable|integer',
], [
    'nama_karyawan.required' => 'Data tidak valid. Nama karyawan wajib diisi.',
    'id_no.required' => 'Data tidak valid. ID NO wajib diisi.',
    'position.required' => 'Data tidak valid. Position wajib diisi.',
    'department.required' => 'Data tidak valid. Department wajib diisi.',
    'training_details.required' => 'Data tidak valid. Minimal 1 training detail wajib ditambahkan.',
    'training_details.min' => 'Data tidak valid. Minimal 1 training detail wajib ditambahkan.',
    'training_details.*.no_training.required' => 'Data tidak valid. No Training wajib diisi.',
    'training_details.*.tanggal.required' => 'Data tidak valid. Tanggal wajib diisi.',
    'training_details.*.description.required' => 'Data tidak valid. Description wajib diisi.',
    'training_details.*.instructure.required' => 'Data tidak valid. Instructure wajib diisi.',
]);

        // ✅ TAMBAHAN: Cari ulang karyawan_id berdasarkan id_no terbaru
    $karyawan = Karyawan::where('nik', $validated['id_no'])->first();
    $validated['karyawan_id'] = $karyawan?->id;

        $trainingRecord->update($validated);
        // ✅ TAMBAHAN: sync ulang training_program
$programIds = collect($validated['training_details'] ?? [])
    ->pluck('program_id')
    ->filter()
    ->unique();
$trainingRecord->trainingPrograms()->sync($programIds);

app(AutoUploadFileService::class)->syncTrainingRecord($trainingRecord);
        return back()->with('success', 'Training Record berhasil diperbarui');
    }

    public function destroy(TrainingRecord $trainingRecord)
    {
        $trainingRecord->delete();

        app(AutoUploadFileService::class)->removeGenerated(TrainingRecord::class, $trainingRecord->id);
        return back()->with('success', 'Training Record berhasil dihapus');
    }

    /**
     * Search employees for autocomplete
     */
    public function searchKaryawan(Request $request): JsonResponse
    {
        $search = $request->get('q', '');

        $karyawan = Karyawan::query()
            ->where('nama_karyawan', 'like', '%' . $search . '%')

            // ✅ TAMBAHKAN INI: Filter department jika ada
            ->when($request->filled('department'), function ($q) use ($request) {
                $q->where('department', $request->department);
            })

            // Optional: Filter branch/lokasi jika perlu
            ->when($request->filled('branch'), function ($q) use ($request) {
                $q->where('lok', $request->branch);
            })

            ->limit(10) // ✅ Batasi hasil agar tidak terlalu banyak
            ->get(['id', 'nik', 'nama_karyawan', 'jabatan', 'department', 'seksi', 'lok'])
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_karyawan' => $item->nama_karyawan,
                    'jabatan' => $item->jabatan,
                    'department' => $item->department,
                    'seksi' => $item->seksi,
                    'lok' => $item->lok,
                ];
            });

        return response()->json($karyawan);
    }

    public function exportPDF(Request $request, $id = null)
    {
        // === EXPORT SINGLE RECORD BY ID ===
        if ($id) {
            $record = TrainingRecord::with('karyawan:id,nik,lok')->findOrFail($id);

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

            $recordsPerPage = 20;
            $totalRecords = count($trainingRecords);
            $totalPages = max(1, ceil($totalRecords / $recordsPerPage));

            $data = [
                'employee_name' => $record->nama_karyawan,
                'employee_id' => $record->id_no,
                'position' => $record->position,
                'department' => $record->department,
                'training_records' => $trainingRecords,
                'records_per_page' => $recordsPerPage,
                'total_records' => $totalRecords,
                'total_pages' => $totalPages,
                'page_no' => '1',
                'record' => $record
            ];

            $pdf = PDF::loadView('pdf.training-record', $data)
                ->setPaper('a4', 'portrait')
                ->setOption('isRemoteEnabled', true);

            return $pdf->download('Training-Record-' . $record->nama_karyawan . '-' . date('Y-m-d') . '.pdf');
        }

        // === EXPORT ALL RECORDS (LISTING) - DENGAN FILTER ===
        $query = TrainingRecord::query();

        // ✅ FIX: Bungkus search dengan closure agar OR tidak conflict
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nama_karyawan', 'like', '%' . $request->search . '%')
                    ->orWhere('kelompok', 'like', '%' . $request->search . '%')
                    ->orWhereJsonContains('training_details->*.no_training', $request->search);
            });
        }

        // ✅ TAMBAHKAN FILTER DEPARTMENT
        if ($request->filled('department')) {
            $query->where('department', $request->department);
        }

        // ✅ TAMBAHKAN FILTER BRANCH (PJH/PBM)
        if ($request->filled('branch')) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('lok', $request->branch);
            });
        }

        $records = $query->orderBy('kelompok')->orderBy('nama_karyawan')->get();

        $data = [
            'records' => $records,
            'date' => date('d F Y'),
            'user' => auth()->user(),
            'records_per_page' => 20,
            'total_records' => 0,
            'total_pages' => 1,
            // ✅ Kirim juga filter info ke view jika diperlukan
            'filters' => [
                'search' => $request->search,
                'department' => $request->department,
                'branch' => $request->branch,
            ],
        ];

        $pdf = PDF::loadView('pdf.training-record', $data)
            ->setPaper('a4', 'landscape');

        return $pdf->download('Training-Record-List-' . date('Y-m-d') . '.pdf');
    }

    public function exportExcel(Request $request)
    {
        $query = TrainingRecord::query();

        // ✅ FIX: Bungkus search dengan closure
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('nama_karyawan', 'like', '%' . $request->search . '%')
                    ->orWhere('kelompok', 'like', '%' . $request->search . '%')
                    ->orWhereJsonContains('training_details->*.no_training', $request->search);
            });
        }

        // ✅ TAMBAHKAN FILTER DEPARTMENT
        if ($request->filled('department')) {
            $query->where('department', $request->department);
        }

        // ✅ TAMBAHKAN FILTER BRANCH (PJH/PBM)
        if ($request->filled('branch')) {
            $query->whereHas('karyawan', function ($q) use ($request) {
                $q->where('lok', $request->branch);
            });
        }

        $records = $query->orderBy('kelompok')->orderBy('nama_karyawan')->get();

        $data = [];
        $data[] = ['FO-1416-2', '', '', '', '', ''];
        $data[] = ['PT PIPA MAS PUTIH', '', '', '', '', ''];
        $data[] = ['TRAINING RECORDS - ALL EMPLOYEES', '', '', '', '', ''];
        $data[] = ['', '', '', '', '', ''];
        $data[] = ['No', 'Kelompok', 'Nama Karyawan', 'NIK', 'Jabatan', 'Departemen', 'Branch']; // ✅ Tambah kolom Branch

        foreach ($records as $index => $item) {
            // ✅ Ambil data branch dari relasi karyawan
            $branch = $item->karyawan ? $item->karyawan->lok : '-';

            $data[] = [
                $index + 1,
                $item->kelompok,
                $item->nama_karyawan,
                $item->id_no,
                $item->position,
                $item->department,
                $branch, // ✅ Tampilkan branch di Excel
            ];
        }

        $filename = 'Training-Record-' . date('Y-m-d') . '.xlsx';

        return Excel::download(
            new class($data) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithTitle {
                private $data;

                public function __construct($data)
                {
                    $this->data = $data;
                }
                public function array(): array
                {
                    return $this->data;
                }
                public function headings(): array
                {
                    return [];
                }
                public function title(): string
                {
                    return 'Training Records';
                }
            },
            $filename
        );
    }

    /**
     * Export single record to PDF by ID
     */
    public function exportPdfById($id)
    {
        return $this->exportPDF(request(), $id);
    }

    /**
     * Export single record to Excel by ID
     */
    // Di TrainingRecordController@exportExcelById()
public function exportExcelById($id)
{
    // ✅ Load relasi karyawan dengan kolom yang diperlukan
    $record = TrainingRecord::with('karyawan:id,nik,lok')->findOrFail($id);
    
    $filename = 'Training-Record-' . $record->nama_karyawan . '-' . date('Y-m-d') . '.xlsx';
    
    return Excel::download(new \App\Exports\TrainingRecordExport($record), $filename);
}

    // app/Http/Controllers/TrainingRecordController.php

    /**
     * Update single training detail within a record
     */
    public function updateDetail(Request $request, $recordId, $detailIndex)
    {
                // dd($request->all(), $recordId, $detailIndex);

        $record = TrainingRecord::findOrFail($recordId);

        // dd($record->training_details);
        // Validasi input
        $validated = $request->validate([
            'no_training' => 'nullable|string',
            'tanggal' => 'nullable|date',
            'description' => 'nullable|string',
            'instructure' => 'nullable|string',
            'remarks' => 'nullable|in:Internal,Eksternal',
        ]);

        // Get current training_details array
        $details = $record->training_details ?? [];

        // dd($details[$detailIndex]);

        // Check if index exists
        if (!isset($details[$detailIndex])) {
            // return back()->with('error', 'Training detail tidak ditemukan');
            return true;
        }

        // Update only the fields that were sent
        $details[$detailIndex] = array_merge($details[$detailIndex], $validated);

        // Save back to record
        $record->update(['training_details' => $details]);

        return back()->with('success', 'Training detail berhasil diperbarui');
    }

    /**
     * Delete single training detail within a record
     */
    public function deleteDetail(Request $request, $recordId, $detailIndex)
    {
        $record = TrainingRecord::findOrFail($recordId);

        $details = $record->training_details ?? [];

        // Check if index exists
        if (!isset($details[$detailIndex])) {
            return back()->with('error', 'Training detail tidak ditemukan');
        }

        // Remove the item at index
        array_splice($details, $detailIndex, 1);

        // Re-index array to avoid gaps
        $details = array_values($details);

        // Save back to record
        $record->update(['training_details' => $details]);

        return back()->with('success', 'Training detail berhasil dihapus');
    }
}
