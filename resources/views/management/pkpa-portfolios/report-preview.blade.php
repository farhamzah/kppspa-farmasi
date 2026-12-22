<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - MY PKPA</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 20px; color: #17212b; font: 14px/1.45 Arial, sans-serif; }
        main { max-width: 1150px; margin: auto; }
        h1 { margin: 0 0 6px; font-size: 22px; }
        p { margin: 6px 0 12px; }
        nav { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
        nav a, nav button { display: inline-flex; align-items: center; min-height: 40px; border: 1px solid #aab8c5; border-radius: 6px; background: #fff; padding: 6px 10px; color: #12566b; font: inherit; text-decoration: none; }
        nav button { cursor: pointer; }
        dl { display: flex; flex-wrap: wrap; gap: 8px 24px; margin: 0 0 12px; }
        dt, dd { display: inline; margin: 0; }
        dt { font-weight: bold; }
        .table-wrap { overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; min-width: 700px; font-size: 12px; }
        th, td { border: 1px solid #cbd5df; padding: 6px; text-align: center; overflow-wrap: anywhere; }
        th { background: #f1f5f9; }
        th:nth-child(-n+2), td:nth-child(-n+2) { text-align: left; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        @media print {
            body { margin: 0; }
            nav { display: none; }
            .table-wrap { overflow: visible; }
            table { min-width: 0; font-size: 10px; }
        }
    </style>
</head>
<body @if($printMode) onload="window.print()" @endif>
    <main>
        <nav aria-label="Keluaran rekap">
            <a href="{{ route('management.pkpa-portfolios.index', $filters) }}">Kembali ke Rekap</a>
            <button type="button" onclick="window.print()">Cetak A4</button>
            <a href="{{ route('management.pkpa-portfolios.upload-report.pdf', $filters) }}">Unduh PDF</a>
            <a href="{{ route('management.pkpa-portfolios.upload-report', $filters) }}">Unduh Excel</a>
        </nav>
        <h1>{{ $title }}</h1>
        <p>MY PKPA Farmasi UBP · {{ count($rows) }} mahasiswa</p>
        <dl>
            @foreach($summary as $label => $value)
                <div><dt>{{ $label }}:</dt> <dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
        <p>Terunggah: PDF tersedia. Sel kosong: belum ada PDF. Bukan status persetujuan.</p>
        <div class="table-wrap" role="region" aria-label="Rekap unggahan" tabindex="0">
            <table>
                <thead><tr>@foreach($headings as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($headings) }}">Tidak ada mahasiswa sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
