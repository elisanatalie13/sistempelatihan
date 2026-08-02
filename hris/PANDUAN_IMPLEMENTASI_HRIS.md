# Panduan Implementasi Fitur HRIS

Dokumen ini mengikuti kode yang benar-benar ada pada proyek ini. Root aplikasi Laravel adalah `C:\xampp\htdocs\hris\hris\hris`.

## 0. Alur satu fitur

Setiap tombol/fitur harus tersambung dalam urutan berikut.

```text
Vue page (klik tombol/form/filter)
  -> route web.php (URL + HTTP method)
  -> Controller (query, validasi, simpan/hapus/export)
  -> Model + migration (kolom dan relasi database)
  -> Vue menerima props Inertia dan menampilkan hasil
```

Contoh tombol tambah:

```vue
<!-- resources/js/Pages/Karyawan.vue -->
<button @click="openModal">Add Karyawan</button>
```

`openModal()` hanya membuka modal. Saat tombol Simpan ditekan, fungsi `submit()` mengirim `form.post(route('karyawan.store'))`. Route `POST /karyawan` lalu menjalankan `KaryawanController::store()`, melakukan validasi, dan menyimpan model.

## 1. Menu Karyawan

### Lokasi kode

| Keperluan | File dan fungsi |
| --- | --- |
| Tampilan, tombol Add/Edit/Delete, modal, search, pagination | `resources/js/Pages/Karyawan.vue` — `openModal` baris 70, `openEditModal` 76, `submit` 95, `deleteKaryawan` 149, export 160 dan 175 |
| Query/filter/CRUD/export | `app/Http/Controllers/KaryawanController.php` — `index` 14, `store` 198, `update` 217, `destroy` 236, PDF 242, Excel 273 |
| URL endpoint | `routes/web.php` — bagian `// Karyawan routes` |
| Struktur tabel | `database/migrations/2026_01_15_000003_create_karyawan_table.php` |
| Model | `app/Models/Karyawan.php` |
| PDF | `resources/views/pdf/karyawan.blade.php` |
| Excel | `app/Exports/KaryawanExport.php` |

### Add dan edit karyawan

1. Di Vue, `openModal()` harus mereset form dan `editingId = null`.
2. `openEditModal(item)` menyalin nilai dari baris tabel ke `form`, lalu mengisi `editingId = item.id`.
3. `submit()` memilih route berdasarkan `editingId`:

```js
if (editingId.value) {
  form.post(route('karyawan.update', editingId.value))
} else {
  form.post(route('karyawan.store'))
}
```

4. Pastikan route POST berikut ada di `routes/web.php`:

```php
Route::post('/karyawan', [KaryawanController::class, 'store'])->name('karyawan.store');
Route::post('/karyawan/{karyawan}', [KaryawanController::class, 'update'])->name('karyawan.update');
```

5. Pada `KaryawanController::store()` dan `update()`, tambahkan atau ubah aturan input pada `$request->validate([...])`; jangan hanya menambah field di Vue.

### Search, department, dan pagination

Di Vue, `searchForm` menyimpan `search`, `department`, `lok`, dan `per_page`. Pada perubahan input/filter, kirim GET ke index dengan parameter tersebut. Controller sudah menerapkan query berikut:

```php
$query->where(function ($q) use ($request) {
    $q->where('nama_karyawan', 'like', '%' . $request->search . '%')
      ->orWhere('nik', 'like', '%' . $request->search . '%');
});
$query->where('department', $request->department);
$karyawan = $query->paginate($request->per_page ?? 10)->withQueryString();
```

`withQueryString()` wajib dipertahankan agar search/filter tidak hilang saat menekan Next/Previous. Di Vue, gunakan URL paginator Laravel:

```vue
<Link v-if="karyawans.prev_page_url" :href="karyawans.prev_page_url">← Previous</Link>
<Link v-if="karyawans.next_page_url" :href="karyawans.next_page_url">Next →</Link>
```

`<select>` bawaan browser tidak dapat diatur scroll-nya secara konsisten. Jika daftar department panjang, ganti dengan dropdown custom:

```vue
<div v-if="openDepartment" class="max-h-60 overflow-y-auto rounded border bg-white">
  <button v-for="department in departments" :key="department"
          class="block w-full px-3 py-2 text-left hover:bg-gray-100"
          @click="searchForm.department = department; handleSearch(); openDepartment = false">
    {{ department }}
  </button>
</div>
```

### Delete dengan pertanyaan yakin

Kode saat ini sudah benar di `deleteKaryawan()`:

```js
if (confirm('Apakah Anda yakin ingin menghapus data ini?')) {
  router.delete(route('karyawan.destroy', id), { preserveScroll: true })
}
```

Route harus memakai `DELETE`, dan `KaryawanController::destroy(Karyawan $karyawan)` menjalankan `$karyawan->delete()`.

### PDF dan Excel

Tombol frontend hanya membuka URL, misalnya `route('karyawan.export-excel', params)`. Pekerjaan sesungguhnya ada di controller:

```php
return Excel::download(new KaryawanExport($data, date('d-m-Y H:i')), 'Karyawan.xlsx');
```

PDF memakai:

```php
$pdf = PDF::loadView('pdf.karyawan', $data)->setPaper('a4', 'landscape');
return $pdf->download('Karyawan.pdf');
```

Artinya desain tabel PDF diubah pada `resources/views/pdf/karyawan.blade.php`, bukan di Vue.

## 2. Training Program

### Lokasi kode

| Keperluan | Lokasi |
| --- | --- |
| Halaman/tombol/form/filter | `resources/js/Pages/TrainingProgram.vue` |
| Index, CRUD, filter, PDF/Excel | `app/Http/Controllers/TrainingProgramController.php` |
| Model field/relasi | `app/Models/TrainingProgram.php` |
| Route | `routes/web.php`, bagian Training Program |
| PDF/Excel | `resources/views/pdf/training-program.blade.php`, `app/Exports/TrainingProgramExport.php` |

### Tombol Add, export, search, filter

- Tombol Add memanggil `openModal()`; tombol simpan memanggil `submit()`.
- `submit()` mengirim POST ke `training-program.store` atau `training-program.update`.
- Tombol export memanggil `exportPDF()` dan `exportExcel()`, yang harus membawa parameter filter aktif supaya file sama dengan tabel.
- `TrainingProgramController::index()` baris 39–53 melakukan search title dan filter department, location, year, serta month.
- Urutan upload/terbaru dibuat dengan:

```php
if ($request->sort === 'terbaru') {
    $query->orderBy('id', 'desc');
} else {
    $query->orderBy('id', 'asc')->orderBy('training_title', 'asc');
}
```

### Lima kali training date dan status

Konsepnya: satu program punya tanggal utama dan empat tanggal tambahan. Field telah dipakai pada Vue, model, dan validasi controller:

```php
'training_date' => 'required|date',
'training_status' => 'required|in:P,A,R',
'training_date_2' => 'nullable|date',
'training_status_2' => 'nullable|in:P,A,R',
// lanjut sampai _5
```

Form Vue memakai flag misalnya `hasSecondTraining`. Tombol pertanyaan “ingin tambah status training?” cukup mengubah flag agar blok berikut tampil:

```vue
<button v-if="!hasSecondTraining" type="button" @click="hasSecondTraining = true">
  Ingin tambah jadwal training?
</button>
<section v-if="hasSecondTraining">
  <input v-model="form.training_date_2" type="date">
  <select v-model="form.training_status_2">
    <option value="P">P</option><option value="A">A</option><option value="R">R</option>
  </select>
</section>
```

**Perbaikan database wajib:** kode memakai kolom `_2` sampai `_5`, tetapi migration penambah kolom tersebut tidak ada. Buat migration:

```bash
php artisan make:migration add_training_sessions_to_training_program_table --table=training_program
```

Isi method `up()`:

```php
Schema::table('training_program', function (Blueprint $table) {
    foreach ([2, 3, 4, 5] as $number) {
        $table->date("training_date_{$number}")->nullable()->after('training_date');
        $table->enum("training_status_{$number}", ['P', 'A', 'R'])->nullable();
    }
});
```

Setelah itu jalankan `php artisan migrate`.

## 3. Training Instruction

### Lokasi kode

| Keperluan | Lokasi |
| --- | --- |
| UI, dropdown, detail, export per item | `resources/js/Pages/TrainingInstruction.vue` |
| Query/relasi/CRUD/export | `app/Http/Controllers/TrainingInstructionController.php` |
| Relasi | `app/Models/TrainingInstruction.php` |
| PDF | `resources/views/pdf/training-instruction.blade.php` |
| Excel | `app/Exports/TrainingInstructionExport.php` |

### Mengambil judul dan tanggal dari Training Program

Controller `index()` mengirim `trainingPrograms` ke Vue. Data itu harus berisi minimal `id`, `training_title`, dan tanggal. Saat user memilih program, simpan ID dan salin nilainya:

```js
const selectProgram = (program) => {
  form.training_program_id = program.id
  form.judul_pelatihan = program.training_title
  form.tanggal = program.training_date
}
```

Pada model, relasi wajib ada:

```php
public function trainingProgram()
{
    return $this->belongsTo(TrainingProgram::class, 'training_program_id');
}
```

Controller lalu membaca relasi tersebut dengan `with(['trainingProgram', 'instrukturKaryawan', 'pesertaKaryawan'])`.

### Dropdown karyawan/instruktur dan detail

`searchKaryawan()` di Vue memanggil route `training-instruction.search-karyawan`. Backend `searchKaryawan()` mencari `nama_karyawan`/`nik` dan mengembalikan JSON. Saat dipilih:

```js
form.instruktur_karyawan_id = karyawan.id
form.instruktur = karyawan.nama_karyawan
```

Peserta many-to-many disimpan pada pivot `training_instruction_karyawan`; relasinya berada di model `pesertaKaryawan()`. Detail modal dibuat dengan `openDetailModal(item)`, menyalin item ke `detailData`, lalu membuka `showDetailModal`.

### Export per training

Jangan gunakan export daftar (`/export-pdf`) untuk satu data. Gunakan ID:

```js
window.open(route('training-instruction.export-pdf-id', id), '_blank')
window.open(route('training-instruction.export-excel-id', id), '_blank')
```

Route dan controller sudah ada: `exportPdfById($id)` serta `exportExcelById($id)`. PDF memuat satu `$instruction`; Excel membuat `new TrainingInstructionExport($instruction)`.

Data terbaru di atas berasal dari `orderBy('id', 'desc')`. Search, year, show, dan pagination berada pada `index()` serta bagian filter/pagination Vue.

## 4. Training Attendance

### Cara mengambil data dari Training Instruction

File utama: `resources/js/Pages/TrainingAttendance.vue` dan `app/Http/Controllers/TrainingAttendanceController.php`.

1. Controller `index()` mengirim prop `trainingInstructions` dengan `id`, `judul_pelatihan`, `tanggal`, waktu, tempat, dan instruktur.
2. Vue menyediakan dropdown topik melalui `searchTopik()`.
3. Saat instruction dipilih, isi form dari objek instruction:

```js
const selectInstruction = (instruction) => {
  form.training_instruction_id = instruction.id
  form.topik = instruction.judul_pelatihan
  form.tanggal = instruction.tanggal
  form.tempat = instruction.tempat
  form.waktu_dari = instruction.waktu_dari
  form.waktu_sampai = instruction.waktu_sampai
  form.instruktur = instruction.instruktur
}
```

4. Simpan `training_instruction_id` di tabel attendance. Model sudah memiliki `trainingInstruction()` dengan `belongsTo`.

Detail, search, filter year, show, Previous/Next dan export per ID masing-masing tersedia di `TrainingAttendance.vue`; controller menyediakan `exportPdfById()` dan `exportExcelById()`. Desain PDF ada di `resources/views/pdf/training-attendance.blade.php`; export Excel per data di `app/Exports/TrainingAttendanceExport.php`.

## 5. Training Evaluation

File utama: `resources/js/Pages/TrainingEvaluation.vue`, `app/Http/Controllers/TrainingEvaluationController.php`, dan `app/Models/TrainingEvaluation.php`.

### Dropdown program dan tanggal evaluasi

Controller mengirim program dengan query:

```php
TrainingProgram::select('id', 'training_title', 'evaluation_date')->orderBy('training_title')->get()
```

Pada Vue, saat judul dipilih:

```js
const selectProgram = (program) => {
  form.training_program_id = program.id
  form.judul_pelatihan = program.training_title
  form.tanggal = program.evaluation_date
}
```

Peserta dan penilai dicari lewat endpoint `training-evaluation.search-karyawan`, lalu simpan ID, NIK, nama, department, dan jabatan. Search tabel memakai `nama_peserta`; location dan year diproses dalam `TrainingEvaluationController::index()`.

Export per evaluasi memakai `exportPDFById(id)`/`exportExcelById(id)` dan endpoint `training-evaluation.export-*-id`. PDF: `resources/views/pdf/training-evaluation.blade.php`; Excel: `app/Exports/TrainingEvaluationExport.php`.

## 6. Training Record

File utama: `resources/js/Pages/TrainingRecord.vue`, `app/Http/Controllers/TrainingRecordController.php`, dan `app/Models/TrainingRecord.php`.

### Mengambil karyawan dan detail training

- Dropdown karyawan memanggil `training-record.search-karyawan`; ketika dipilih simpan `karyawan_id`, nama, NIK, position, dan department.
- Relasi program memakai pivot `training_record_program` melalui `trainingPrograms()`.
- `training_details` adalah JSON/array untuk nomor training, tanggal, description, remarks, dan instruktur. Ketika memilih program, salin data program dan instruction ke object detail sebelum `form.training_details.push(detail)`.
- Modal detail menggunakan `openDetailModal()`. Edit/hapus detail menggunakan route `training-record.detail.update` dan `training-record.detail.delete`; controller menyimpan perubahan dalam `updateDetail()` dan menghapus indeks dalam `deleteDetail()`.

Search/filter department/lokasi/show/pagination ada pada `index()` dan Vue. PDF per record: `resources/views/pdf/training-record.blade.php`; Excel: `app/Exports/TrainingRecordExport.php`.

## 7. Upload File per Karyawan

### Struktur dan lokasi

- Kategori lima folder: `app/Http/Controllers/UploadFileController.php`, property `$categories` baris 17.
- UI alur kategori → daftar karyawan → upload: `resources/js/Pages/UploadFile/Index.vue`, `Category.vue`, `Upload.vue`.
- Tampilan folder/modal: `resources/js/Pages/UploadFile.vue`.
- File fisik: `storage/app/public/uploads/{category}/{nik}`.

### Alur upload yang benar

1. Cari karyawan melalui `GET /upload-file/{category}/search`; controller mencari `nama_karyawan` atau `nik`, dan filter `lok` bila tipe dipilih.
2. Klik karyawan membuka `GET /upload-file/{category}/{karyawanId}`. Method `showKaryawan()` mengirim info karyawan, daftar file lama, search file, dan show per page.
3. Form harus memakai `FormData`; file dikirim dengan key `files[]`.
4. `upload()` memvalidasi, menyimpan file pada disk `public`, lalu membuat baris `UploadFile`.
5. Download memakai `Storage::disk('public')->download(...)`; hapus harus menghapus file fisik dulu lalu database.

### Wajib menolak file di atas 5 MB

Pada `UploadFileController::upload()` saat ini aturan belum memiliki `max`, sehingga file 9 MB lolos. Ubah menjadi:

```php
$request->validate([
    'files' => 'required|array',
    'files.*' => 'required|file|max:5120|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png',
], [
    'files.required' => 'Data karyawan belum dipilih atau file belum dipilih.',
    'files.*.max' => 'Data tidak valid atau ukuran file terlalu besar.',
]);
```

`5120` adalah KB = 5 MB. Tambahkan validasi cepat di Vue bila ingin, tetapi controller tetap menjadi perlindungan utama.

## 8. Upload Dokumentasi

Lokasi: `resources/js/Pages/UploadDokumentasi.vue` dan `app/Http/Controllers/UploadDokumentasiController.php`.

### Otomatis menentukan foto/video

Tambahkan handler Vue pada input file:

```js
const onFileChange = (event) => {
  const file = event.target.files?.[0]
  form.file = file
  if (!file) return
  form.tipe_konten = file.type.startsWith('video/') ? 'video' : 'foto'
}
```

```vue
<input type="file" accept="image/*,video/*" @change="onFileChange">
```

### Validasi 5 MB foto, 50 MB video

Tambahkan setelah `$file = $request->file('file')` di `UploadDokumentasiController::store()`:

```php
$isVideo = str_starts_with($file->getMimeType(), 'video/');
$maxBytes = $isVideo ? 50 * 1024 * 1024 : 5 * 1024 * 1024;

if ($file->getSize() > $maxBytes) {
    return back()->withErrors([
        'file' => 'Data tidak valid atau ukuran file terlalu besar.'
    ]);
}
```

Search nama file/uploader sudah berada di `index()` controller. Untuk filter tipe, tambahkan:

```php
if ($request->filled('tipe_konten')) {
    $query->where('tipe_konten', $request->tipe_konten);
}
```

Tambahkan select `v-model="filters.tipe_konten"` di Vue dan kirim param tersebut dalam `applyFilters()`.

## 9. Audit Trail

### Lokasi kode

- Tampilan/search/filter/reset/detail: `resources/js/Pages/AuditTrail/Index.vue`.
- Query audit: `app/Http/Controllers/AuditTrailController.php`.
- Table/model: `app/Models/AuditTrail.php` dan migration `2026_02_03_145713_create_audit_trails_table.php`.
- Catatan otomatis CRUD: `app/Observers/*Observer.php`.
- Pendaftaran seluruh observer: `app/Providers/EventServiceProvider.php`.

`AuditTrailController::index()` sudah menangani action, model type, user, date range, deskripsi/search, dan pagination. `applyFilters()` mengirim parameter GET; `resetFilters()` mengosongkan seluruh nilai lalu memanggil `applyFilters()`.

### Mencatat semua aktivitas

Observer otomatis mencatat `created`, `updated`, dan `deleted`. Pola observer sudah terlihat pada `KaryawanObserver`:

```php
AuditTrail::create([
  'user_id' => Auth::id(),
  'action' => 'updated',
  'model_type' => get_class($model),
  'model_id' => $model->id,
  'old_values' => $model->getOriginal(),
  'new_values' => $model->toArray(),
  'description' => '...',
  'ip_address' => request()->ip(),
  'user_agent' => request()->userAgent(),
]);
```

Observer tidak menangkap kegiatan membaca, export, dan download. Untuk itu, tambahkan log manual pada method `exportPDF`, `exportExcel`, `download`, atau `show` yang relevan. Jangan membuat log manual untuk create/update/delete bila observer model yang sama sudah aktif, karena hasilnya akan dobel.

## Pemeriksaan setelah perubahan

```bash
php artisan migrate
php artisan route:list
php artisan optimize:clear
npm run build
```

Uji minimal: tambah, edit, delete (jawab Batal dan OK), search, filter, Next/Previous, export PDF, export Excel, file 5 MB, file 5.1 MB, foto 5 MB, dan video 50 MB.
