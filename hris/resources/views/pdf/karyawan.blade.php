<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Data Karyawan</title>
    <style>
        body { font-family: sans-serif; font-size: 11px; }
        h2 { text-align: center; margin-bottom: 5px; }
        p.subtitle { text-align: center; margin-top: 0; color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #333; padding: 6px 8px; text-align: left; }
        th { background-color: #f0f0f0; }
    </style>
</head>
<body>
    <h2>PT. Pipa Mas Putih</h2>
    <p class="subtitle">Data Karyawan - Dicetak: {{ $date }}</p>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>NIK</th>
                <th>Nama Karyawan</th>
                <th>Department</th>
                <th>Seksi</th>
                <th>Jabatan</th>
                <th>Lok</th>
                <th>Manager</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($karyawan as $index => $item)
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>{{ $item->nik }}</td>
                <td>{{ $item->nama_karyawan }}</td>
                <td>{{ $item->department }}</td>
                <td>{{ $item->seksi }}</td>
                <td>{{ $item->jabatan }}</td>
                <td>{{ $item->lok }}</td>
                <td>{{ $item->manager }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>