<?php

namespace App\Http\Controllers;

use App\Models\KeyPerformanceIndicator;
use App\Models\TrainingProgram; // ✅ TAMBAHAN — taruh di sini juga
use Illuminate\Http\Request;
use Inertia\Inertia;
use PDF;
use Maatwebsite\Excel\Facades\Excel;

class KeyPerformanceIndicatorController extends Controller
{
    public function index(Request $request)
    {
        $query = KeyPerformanceIndicator::query();

        // Search by month name or number
        if ($request->has('search') && $request->search) {
            $query->whereMonth('tanggal_dari', 'like', '%' . $request->search . '%');
        }

        // Filter by year
        if ($request->year && $request->year !== 'all') {
            $query->whereYear('tanggal_dari', $request->year);
        }

        $indicators = $query->orderBy('tanggal_dari', 'desc')->paginate($request->get('per_page', 10))->withQueryString();

        // Get available years from tanggal_dari
        $years = KeyPerformanceIndicator::selectRaw('YEAR(tanggal_dari) as year')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year')
            ->toArray();

        // If no years exist, provide current year as default
        if (empty($years)) {
            $years = [date('Y')];
        }

        return Inertia::render('KeyPerformanceIndicator', [
            'indicators' => $indicators,
            'years' => $years,
            'filters' => [
                'search' => $request->search ?? '',
                'year' => $request->year ?? 'all',
                'per_page' => $request->per_page ?? 10,
            ],
            'userRole' => auth()->user()->role,
        ]);
    }

    // ✅ TARUH KEDUA METHOD BARU DI SINI — persis di antara index() dan store()

    /**
     * Hitung plan & aktual dari training_program dalam rentang tanggal,
     * plus kumpulkan id training_program yang berkontribusi (untuk relasi pivot)
     */
    private function calculatePlanAktual($tanggalDari, $tanggalSampai)
    {
        $programs = TrainingProgram::all();
        $plan = 0;
        $aktual = 0;
        $programIds = [];
        $slots = [
            ['date' => 'training_date', 'status' => 'training_status'],
            ['date' => 'training_date_2', 'status' => 'training_status_2'],
            ['date' => 'training_date_3', 'status' => 'training_status_3'],
            ['date' => 'training_date_4', 'status' => 'training_status_4'],
            ['date' => 'training_date_5', 'status' => 'training_status_5'],
        ];
        foreach ($programs as $program) {
            foreach ($slots as $slot) {
                $date = $program->{$slot['date']};
                $status = $program->{$slot['status']};
                if (!$date) {
                    continue;
                }
                $dateOnly = date('Y-m-d', strtotime($date));
                if ($dateOnly >= $tanggalDari && $dateOnly <= $tanggalSampai) {
                    if ($status === 'P') {
                        $plan++;
                        $programIds[] = $program->id;
                    } elseif ($status === 'A') {
                        $aktual++;
                        $programIds[] = $program->id;
                    }
                    // status 'R' sengaja diabaikan
                }
            }
        }
        return [
            'plan' => $plan,
            'aktual' => $aktual,
            'program_ids' => array_unique($programIds),
        ];
    }

    /**
     * Endpoint dipanggil dari frontend untuk auto-fill Aktual & Plan
     */
    public function calculate(Request $request)
    {
        $validated = $request->validate([
            'tanggal_dari' => 'required|date',
            'tanggal_sampai' => 'required|date',
        ]);
        $result = $this->calculatePlanAktual($validated['tanggal_dari'], $validated['tanggal_sampai']);
        return response()->json([
            'plan' => $result['plan'],
            'aktual' => $result['aktual'],
        ]);
    }

    // ✅ SAMPAI SINI — method baru berhenti, lanjut method lama di bawah
    public function store(Request $request)
    {
        $validated = $request->validate([
            'tanggal_dari' => 'required|date',
            'tanggal_sampai' => 'required|date',
            'aktual' => 'required|integer',
            'plan' => 'required|integer',
            'hasil' => 'required|string',
        ]);

        $indicator = KeyPerformanceIndicator::create($validated);

// ✅ TAMBAHAN: sync relasi ke training_program yang berkontribusi
$result = $this->calculatePlanAktual($validated['tanggal_dari'], $validated['tanggal_sampai']);
$indicator->trainingPrograms()->sync($result['program_ids']);

return back()->with('success', 'Key Performance Indicator berhasil ditambahkan');
    }

    public function update(Request $request, KeyPerformanceIndicator $keyPerformanceIndicator)
    {
        $validated = $request->validate([
            'tanggal_dari' => 'required|date',
            'tanggal_sampai' => 'required|date',
            'aktual' => 'required|integer',
            'plan' => 'required|integer',
            'hasil' => 'required|string',
        ]);

        $keyPerformanceIndicator->update($validated);

        // ✅ TAMBAHAN: sync ulang
    $result = $this->calculatePlanAktual($validated['tanggal_dari'], $validated['tanggal_sampai']);
    $keyPerformanceIndicator->trainingPrograms()->sync($result['program_ids']);

        return back()->with('success', 'Key Performance Indicator berhasil diperbarui');
    }

    public function destroy(KeyPerformanceIndicator $keyPerformanceIndicator)
    {
        $keyPerformanceIndicator->delete();

        return back()->with('success', 'Key Performance Indicator berhasil dihapus');
    }

    public function exportPDF(Request $request)
    {
        
ini_set('memory_limit', '2048M');
set_time_limit(3000);
        // Get all indicators without pagination for PDF export
        $query = KeyPerformanceIndicator::query();

        // Apply same filters as indexa
        if ($request->search) {
            $query->whereMonth('tanggal_dari', 'like', '%' . $request->search . '%');
        }

        if ($request->year && $request->year !== 'all') {
            $query->whereYear('tanggal_dari', $request->year);
        }

        $indicators = $query->orderBy('tanggal_dari', 'desc')->get();

        // Get year from tanggal_dari or use current year
        $year = $request->year && $request->year !== 'all'
            ? $request->year
            : ($indicators->first() ? date('Y', strtotime($indicators->first()->tanggal_dari)) : date('Y'));

        $data = [
            'indicators' => $indicators,
            'year' => $year,
            'date' => date('d F Y'),
        ];

        // Use landscape orientation for KPI
        $pdf = PDF::loadView('pdf.key-performance-indicator', $data)
            ->setPaper('a4', 'landscape');

        return $pdf->download('Key-Performance-Indicator-' . $year . '.pdf');
    }

    public function exportExcel(Request $request)
    {
        $query = KeyPerformanceIndicator::query();

        // Apply same filters as index
        if ($request->search) {
            $query->whereMonth('tanggal_dari', 'like', '%' . $request->search . '%');
        }

        if ($request->year && $request->year !== 'all') {
            $query->whereYear('tanggal_dari', $request->year);
        }

        $indicators = $query->orderBy('tanggal_dari', 'desc')->get();

        $year = $request->year && $request->year !== 'all'
            ? $request->year
            : ($indicators->first() ? date('Y', strtotime($indicators->first()->tanggal_dari)) : date('Y'));

        $data = [];

        // Header rows like PDF
        $data[] = ['PT. PIPA MAS PUTIH', '', '', '', ''];
        $data[] = ['Key Performance Indicator - Year ' . $year, '', '', '', ''];
        $data[] = ['', '', '', '', ''];

        // Info row
        $data[] = ['Tanggal Cetak:', date('d F Y'), '', '', ''];
        $data[] = ['', '', '', '', ''];

        // Table header
        $data[] = ['No', 'Periode', 'Aktual', 'Plan', 'Hasil (%)'];

        // Data rows
        foreach ($indicators as $index => $item) {
            $periode = ($item->tanggal_dari ? date('d/m/Y', strtotime($item->tanggal_dari)) : '-') .
                      ' - ' .
                      ($item->tanggal_sampai ? date('d/m/Y', strtotime($item->tanggal_sampai)) : '-');

            $data[] = [
                $index + 1,
                $periode,
                $item->aktual,
                $item->plan,
                $item->hasil,
            ];
        }

        // Footer rows like PDF
        $data[] = ['', '', '', '', ''];
        $data[] = ['Generated by HRIS System', '', '', '', ''];
        $data[] = [date('d F Y'), '', '', '', ''];

        $filename = 'Key-Performance-Indicator-' . $year . '.xlsx';

        return Excel::download(
            new class ($data, $year) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithStyles, \Maatwebsite\Excel\Concerns\WithColumnWidths, \Maatwebsite\Excel\Concerns\WithTitle {
            private $data;
            private $year;

            public function __construct($data, $year)
            {
                $this->data = $data;
                $this->year = $year;
            }

            public function array(): array
            {
                return $this->data;
            }

            public function headings(): array
            {
                return [];
            }

            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet)
            {
                return [
                    1 => ['font' => ['bold' => true, 'size' => 14]],
                    2 => ['font' => ['bold' => true, 'size' => 12]],
                    6 => ['font' => ['bold' => true]],
                ];
            }

            public function columnWidths(): array
            {
                return [
                    'A' => 5,
                    'B' => 35,
                    'C' => 15,
                    'D' => 15,
                    'E' => 15,
                ];
            }

            public function title(): string
            {
                return 'Key Performance Indicator - ' . $this->year;
            }
            },
            $filename
        );
    }
}
