<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - MY PKPA</title>
    <style>
        @page { size: A4 landscape; margin: 9mm; }
        * { box-sizing: border-box; }
        body { margin: 20px; color: #17212b; font: 14px/1.4 Arial, sans-serif; }
        main { max-width: 1300px; margin: auto; }
        h1 { margin: 0 0 6px; font-size: 21px; }
        p { margin: 6px 0 12px; }
        nav { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
        nav a, nav button { display: inline-flex; align-items: center; min-height: 40px; border: 1px solid #aab8c5; border-radius: 6px; background: white; padding: 6px 10px; color: #12566b; font: inherit; text-decoration: none; }
        nav button { cursor: pointer; }
        dl { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 0 0 12px; }
        dt, dd { display: inline; margin: 0; }
        dt { font-weight: bold; }
        .table-wrap { overflow-x: auto; }
        table { border-collapse: collapse; table-layout: fixed; width: 100%; min-width: 1040px; font-size: 12px; }
        th, td { border: 1px solid #cbd5df; padding: 6px; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        th { background: #edf3f4; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        th:first-child, td:first-child { text-align: right; }
        th:first-child, td:nth-child(2), td:nth-child(3), td:nth-child(6) { white-space: nowrap; font-variant-numeric: tabular-nums; }
        .draft { color: #92400e; font-weight: bold; }
        @media print {
            body { margin: 0; }
            nav { display: none; }
            .table-wrap { overflow: visible; }
            table { min-width: 0; font-size: 9px; }
            th, td { padding: 4px; }
        }
    </style>
</head>
<body @if($printMode) onload="window.print()" @endif>
    <main>
        <nav aria-label="Keluaran laporan">
            <a href="{{ route('management.pkpa-compre.sessions.index', $query) }}">Kembali ke Jadwal</a>
            <button type="button" onclick="window.print()">Cetak A4</button>
            <a href="{{ route('management.pkpa-compre.sessions.report.pdf', $query) }}">Unduh PDF</a>
            <a href="{{ route('management.pkpa-compre.sessions.report.excel', $query) }}">Unduh Excel</a>
        </nav>
        <h1>{{ $title }}</h1>
        <p>MY PKPA Farmasi UBP / {{ count($rows) }} sesi</p>
        <dl>
            @foreach($metadata as $label => $value)
                <div><dt>{{ $label }}:</dt> <dd>{{ $value }}</dd></div>
            @endforeach
        </dl>
        <p>Draf belum tampil kepada mahasiswa. Laporan ini bukan surat undangan.</p>
        <div class="table-wrap" role="region" tabindex="0" aria-label="Laporan jadwal sidang">
            <table>
                <colgroup>
                    <col style="width:3%"><col style="width:8%"><col style="width:9%">
                    <col style="width:12%"><col style="width:12%"><col style="width:11%">
                    <col style="width:11%"><col style="width:8%"><col style="width:8%">
                    <col style="width:10%"><col style="width:8%">
                </colgroup>
                <thead><tr>@foreach($headings as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>@foreach($row as $value)<td @class(['draft' => $loop->last && str_starts_with($value, 'Draf')])>{{ $value }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($headings) }}">Tidak ada jadwal sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
