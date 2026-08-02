<?php

namespace App\Http\Controllers;

use App\Models\UploadDokumentasi;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Auth\Access\AuthorizationException;

class UploadDokumentasiController extends Controller
{
    public function index(Request $request)
{
    $query = UploadDokumentasi::with('user'); // 🔽 tambahkan with('user')

    if ($request->input('search')) {
        $search = $request->input('search');
        $query->where('nama_file', 'like', "%{$search}%");
        // catatan: search by uploaded_by dihapus karena sekarang isinya angka (id), bukan nama
    }

    $dokumentasis = $query->paginate((int) $request->input('per_page', 10))->withQueryString();

    return Inertia::render('UploadDokumentasi', [
        'dokumentasis' => $dokumentasis,
        'filters' => [
            'search' => $request->input('search', ''),
            'per_page' => $request->input('per_page', 10),
        ],
        'userRole' => auth()->user()->role,
    ]);
}

    public function store(Request $request)
    {
        $validated = $request->validate([
           'file' => 'required|file|mimes:jpg,jpeg,png,gif,mp4,mpeg,mov,avi',
            'tipe_konten' => 'required|in:foto,video',
            'keterangan' => 'nullable|string',
        ], [
            'file.required' => 'File harus dipilih',
            'file.mimes' => 'File harus berformat Foto (JPG, PNG, GIF) atau Video (MP4, MPEG)',
            'tipe_konten.required' => 'Tipe konten harus dipilih',
            'file.uploaded' => 'Upload gagal. Coba ulangi atau cek file.',
        ]);

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $filename = time() . '_' . $file->getClientOriginalName();
            $path = $file->storeAs('dokumentasis', $filename, 'public');

            UploadDokumentasi::create([
                'nama_file' => $file->getClientOriginalName(),
                'file_path' => $path,
                'file_type' => $file->getClientOriginalExtension(),
                'file_size' => $file->getSize(),
                'tipe_konten' => $validated['tipe_konten'],
                'uploaded_by' => auth()->id(), // 🔽 diubah dari auth()->user()->name
                'keterangan' => $validated['keterangan'] ?? null,
            ]);

            return redirect()->route('upload-dokumentasi.index')
                ->with('success', 'File dokumentasi berhasil diupload');
        }

        return back()->with('error', 'Gagal mengupload file');
    }

    public function destroy($id)
    {
        try {
            $uploadDokumentasi = UploadDokumentasi::findOrFail($id);

            // Check if file_path exists and is not null before deleting
            if ($uploadDokumentasi->file_path) {
                \Storage::disk('public')->delete($uploadDokumentasi->file_path);
            }

            // Delete the database record
            $uploadDokumentasi->delete();

            return redirect()->route('upload-dokumentasi.index')
                ->with('success', 'File dokumentasi berhasil dihapus');
        } catch (\Exception $e) {
            \Log::error('Error deleting upload dokumentasi: ' . $e->getMessage());
            return redirect()->route('upload-dokumentasi.index')
                ->with('error', 'Gagal menghapus file: ' . $e->getMessage());
        }
    }

    public function download($id)
    {
        $uploadDokumentasi = UploadDokumentasi::findOrFail($id);
        return \Storage::disk('public')->download($uploadDokumentasi->file_path, $uploadDokumentasi->nama_file);
    }
}
