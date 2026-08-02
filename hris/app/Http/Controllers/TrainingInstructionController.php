<?php

namespace App\Http\Controllers;

use App\Models\TrainingInstruction;
use App\Models\TrainingProgram; // ✅ TAMBAHAN
use App\Models\Karyawan;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Http\JsonResponse;
use PDF;
use Maatwebsite\Excel\Facades\Excel;

class TrainingInstructionController extends Controller
{
    public function index(Request $request)
    {
        $query = TrainingInstruction::with(['trainingProgram', 'instrukturKaryawan', 'pesertaKaryawan']);

        if ($request->search) {
            $query->where('judul_pelatihan', 'like', '%' . $request->search . '%')
                ->orWhere('kelompok', 'like', '%' . $request->search . '%');
        }

        if ($request->year) {
            $query->whereYear('tanggal', $request->year);
        }

        $instructions = $query->orderBy('id', 'desc')->paginate($request->per_page ?? 10)->onEachSide(0)->withQueryString();

        $years = TrainingInstruction::selectRaw('YEAR(tanggal) as year')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year')
            ->toArray();

        if (empty($years)) {
            $years = [date('Y')];
        }

        return Inertia::render('TrainingInstruction', [
            'instructions' => $instructions,
            'years' => $years,
            // ✅ UBAH: kirim id + training_title (bukan cuma pluck teks)
            'trainingPrograms' => TrainingProgram::select(
        'id',
        'training_title',
        'training_date', 'training_status',
        'training_date_2', 'training_status_2',
        'training_date_3', 'training_status_3',
        'training_date_4', 'training_status_4',
        'training_date_5', 'training_status_5'
    )
    ->orderBy('training_title')
    ->get()
    ->map(function ($program) {
        $slots = [
            ['date' => 'training_date', 'status' => 'training_status'],
            ['date' => 'training_date_2', 'status' => 'training_status_2'],
            ['date' => 'training_date_3', 'status' => 'training_status_3'],
            ['date' => 'training_date_4', 'status' => 'training_status_4'],
            ['date' => 'training_date_5', 'status' => 'training_status_5'],
        ];

        $tanggalAktual = null;
        foreach ($slots as $slot) {
            if ($program->{$slot['status']} === 'A' && $program->{$slot['date']}) {
                $tanggalAktual = $program->{$slot['date']};
                break;
            }
        }

        return [
            'id' => $program->id,
            'training_title' => $program->training_title,
            'tanggal_aktual' => $tanggalAktual,
        ];
    }),
            'filters' => [
                'search' => $request->search ?? '',
                'year' => $request->year ?? date('Y'),
                'per_page' => $request->per_page ?? 10,
            ],
            'userRole' => auth()->user()->role,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'training_program_id' => 'nullable|exists:training_program,id', // ✅ TAMBAHAN
            'instruktur_karyawan_id' => 'nullable|exists:karyawan,id', // ✅ TAMBAHKAN DI SINI
            'kelompok' => 'required|string',
            'tempat' => 'required|string',
            'tanggal' => 'required|date',
            'waktu_dari' => 'required|date_format:H:i',
            'waktu_sampai' => 'required|date_format:H:i',
            'judul_pelatihan' => 'required|string',
            'tujuan' => 'required|string',
            'instruktur' => 'required|string',
            'dipersiapkan_oleh' => 'required|string',
            'disetujui_oleh' => 'required|string',
            'participants' => 'nullable|array',
            'equipment' => 'nullable|array',
        ]);

        TrainingInstruction::create($validated);

        // ✅ TAMBAHAN: sync ulang pivot
        // $niks = collect($validated['participants'] ?? [])->pluck('nik')->filter();
        // $karyawanIds = Karyawan::whereIn('nik', $niks)->pluck('id');
        // $trainingInstruction->pesertaKaryawan()->sync($karyawanIds);

        return redirect()->back()->with('success', 'Training Instruction berhasil ditambahkan');
    }

    public function update(Request $request, TrainingInstruction $trainingInstruction)
    {
        $validated = $request->validate([
            'training_program_id' => 'nullable|exists:training_program,id', // ✅ TAMBAHAN
            'instruktur_karyawan_id' => 'nullable|exists:karyawan,id', // ✅ TAMBAHKAN DI SINI
            'kelompok' => 'required|string',
            'tempat' => 'required|string',
            'tanggal' => 'required|date',
            'waktu_dari' => 'required|date_format:H:i',
            'waktu_sampai' => 'required|date_format:H:i',
            'judul_pelatihan' => 'required|string',
            'tujuan' => 'required|string',
            'instruktur' => 'required|string',
            'dipersiapkan_oleh' => 'required|string',
            'disetujui_oleh' => 'required|string',
            'participants' => 'nullable|array',
            'equipment' => 'nullable|array',
        ]);

        $trainingInstruction->update($validated);
         // ✅ Konversi format participants: Instruction -> Attendance (tambah nama_peserta)
    $participantsForAttendance = collect($validated['participants'] ?? [])->map(function ($p) {
        return [
            'nama_karyawan' => $p['nama_karyawan'] ?? '',
            'nik' => $p['nik'] ?? '',
            'nama_peserta' => $p['nama_karyawan'] ?? '', // ✅ duplikasi dari nama_karyawan
            'jabatan' => $p['jabatan'] ?? '',
            'department' => $p['department'] ?? '',
        ];
    })->toArray();

    // ✅ Sync perubahan ke Training Attendance yang terhubung
    \App\Models\TrainingAttendance::where('training_instruction_id', $trainingInstruction->id)
        ->update([
            'kelompok' => $validated['kelompok'],
            'tempat' => $validated['tempat'],
            'tanggal' => $validated['tanggal'],
            'waktu_dari' => $validated['waktu_dari'],
            'waktu_sampai' => $validated['waktu_sampai'],
            'topik' => $validated['judul_pelatihan'],
            'instruktur' => $validated['instruktur'],
            'participants' => json_encode($participantsForAttendance), // ✅ tambahan ini
        ]);
        // ✅ TAMBAHAN: sync ulang pivot
        // $niks = collect($validated['participants'] ?? [])->pluck('nik')->filter();
        // $karyawanIds = Karyawan::whereIn('nik', $niks)->pluck('id');
        // $trainingInstruction->pesertaKaryawan()->sync($karyawanIds);

        return redirect()->back()->with('success', 'Training Instruction berhasil diperbarui');
    }

    public function destroy(TrainingInstruction $trainingInstruction)
    {
        $trainingInstruction->delete();

        return redirect()->back()->with('success', 'Training Instruction berhasil dihapus');
    }

    /**
     * Search employees for autocomplete
     */
    public function searchKaryawan(Request $request): JsonResponse
    {
        $search = $request->get('q', '');

        $karyawan = Karyawan::query()
            ->where('nama_karyawan', 'like', '%' . $search . '%')
            ->get(['id', 'nik', 'nama_karyawan', 'jabatan', 'department'])
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_karyawan' => $item->nama_karyawan,
                    'jabatan' => $item->jabatan,
                    'department' => $item->department,
                ];
            });

        return response()->json($karyawan);
    }

    public function exportPDF(Request $request, $id = null)
    {
        if ($id) {
            $instruction = TrainingInstruction::findOrFail($id);

            $data = [
                'training_title' => $instruction->judul_pelatihan,
                'purpose' => $instruction->tujuan,
                'date' => date('d/m/Y', strtotime($instruction->tanggal)),
                'start_time' => date('H:i', strtotime($instruction->waktu_dari)),
                'end_time' => date('H:i', strtotime($instruction->waktu_sampai)),
                'instructor' => $instruction->instruktur,
                'venue' => $instruction->tempat,
                'participants' => $instruction->participants ?? [],
                'equipment' => $instruction->equipment ?? [],
                'prepared_by' => $instruction->dipersiapkan_oleh ?? '',
                'checked_by' => $instruction->diperiksa_oleh ?? '',
                'approved_by' => $instruction->disetujui_oleh ?? '',
            ];

            $pdf = PDF::loadView('pdf.training-instruction', $data)
                ->setPaper('a4', 'portrait');

            return $pdf->download('Training-Instruction-' . $instruction->id . '-' . date('Y-m-d') . '.pdf');
        }

        $query = TrainingInstruction::query();

        if ($request->search) {
            $query->where('judul_pelatihan', 'like', '%' . $request->search . '%')
                ->orWhere('kelompok', 'like', '%' . $request->search . '%');
        }

        $instructions = $query->orderBy('tanggal', 'desc')->orderBy('judul_pelatihan')->get();

        $data = [
            'instructions' => $instructions,
            'date' => date('d F Y'),
            'user' => auth()->user(),
        ];

        $pdf = PDF::loadView('pdf.training-instruction', $data)
            ->setPaper('a4', 'landscape');

        return $pdf->download('Training-Instruction-List-' . date('Y-m-d') . '.pdf');
    }

    public function exportExcel(Request $request)
    {
        $query = TrainingInstruction::query();

        if ($request->search) {
            $query->where('judul_pelatihan', 'like', '%' . $request->search . '%')
                ->orWhere('kelompok', 'like', '%' . $request->search . '%');
        }

        $instructions = $query->orderBy('tanggal', 'desc')->orderBy('judul_pelatihan')->get();

        $data = [];
        foreach ($instructions as $index => $item) {
            $participants = is_array($item->participants) ? implode(', ', $item->participants) : '';
            $equipment = is_array($item->equipment) ? implode(', ', $item->equipment) : '';

            $data[] = [
                'No' => $index + 1,
                'Kelompok' => $item->kelompok,
                'Tempat' => $item->tempat,
                'Tanggal' => date('d/m/Y', strtotime($item->tanggal)),
                'Waktu' => date('H:i', strtotime($item->waktu_dari)) . ' - ' . date('H:i', strtotime($item->waktu_sampai)),
                'Judul Pelatihan' => $item->judul_pelatihan,
                'Tujuan' => $item->tujuan,
                'Instruktur' => $item->instruktur,
                'Peserta' => $participants,
                'Peralatan' => $equipment,
                'Dipersiapkan Oleh' => $item->dipersiapkan_oleh,
                'Diperiksa Oleh' => $item->diperiksa_oleh,
                'Disetujui Oleh' => $item->disetujui_oleh,
            ];
        }

        $filename = 'Training-Instruction-' . date('Y-m-d') . '.xlsx';

        return Excel::download(
            new class ($data) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithTitle {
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
                return [
                'No',
                'Kelompok',
                'Tempat',
                'Tanggal',
                'Waktu',
                'Judul Pelatihan',
                'Tujuan',
                'Instruktur',
                'Peserta',
                'Peralatan',
                'Dipersiapkan Oleh',
                'Diperiksa Oleh',
                'Disetujui Oleh',
                ];
            }

            public function title(): string
            {
                return 'Training Instruction';
            }
            },
            $filename
        );
    }

    public function exportPdfById($id)
    {
        return $this->exportPDF(request(), $id);
    }

    public function exportExcelById($id)
    {
        $instruction = TrainingInstruction::findOrFail($id);
        $filename = 'Training-Instruction-' . $instruction->id . '-' . date('Y-m-d') . '.xlsx';
        return Excel::download(new \App\Exports\TrainingInstructionExport($instruction), $filename);
    }
}