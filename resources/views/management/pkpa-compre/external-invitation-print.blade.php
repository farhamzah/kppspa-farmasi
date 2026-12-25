<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Draf Undangan Penguji Eksternal</title>
    <style>
        body { color: #111; font: 12pt/1.36 "Times New Roman", Georgia, serif; margin: 1.5rem auto; max-width: 43rem; padding: 0 1rem; }
        h1 { font-size: 13pt; margin: 0; text-decoration: underline; }
        .letter-title { margin: 18px 0 16px; text-align: center; }
        .letter-title p { margin: 3px 0; }
        .draft-label { font: 700 9pt/1.3 Arial, sans-serif; color: #862e22; }
        .letter-address { display: grid; grid-template-columns: minmax(4rem, 7rem) minmax(0, 1fr); column-gap: .75rem; row-gap: .25rem; margin: 0 0 12px; }
        .letter-address dd { margin: 0; overflow-wrap: anywhere; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #d7dce1; padding: .4rem; text-align: left; }
        th { background: #f3f5f7; }
        .table-wrap { overflow-x: auto; }
        .toolbar { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; }
        .note { color: #414a57; font-size: 9pt; }
        .signature-space { width: min(100%, 16rem); margin: 18px 0 8px auto; break-inside: avoid; }
        .signature-space p { margin: 0; }
        .signature-space small { display: block; margin-top: 36px; }
        @media print { .toolbar { display: none; } body { margin: 0; padding: 0; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <p class="toolbar">
        <a href="{{ route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $draft->pkpa_program_id] + request()->only('q')) }}">Kembali ke Surat Undangan Eksternal</a>
        <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
    </p>
    <header>
        @include('management.pkpa-compre.letterhead')
        <div class="letter-title">
            <h1>SURAT UNDANGAN</h1>
            <p>Nomor: [diisi setelah pengesahan]</p>
            <p class="draft-label">DRAF / BELUM DISAHKAN</p>
        </div>
    </header>
    <dl class="letter-address">
        <dt>Yth.</dt><dd>{{ $draft->recipient_name }}</dd>
        <dt>Dari</dt><dd>Dekan Fakultas Farmasi</dd>
        <dt>Perihal</dt><dd>Undangan Menguji Sidang Komprehensif PKPA</dd>
        <dt>Tanggal surat</dt><dd>[tanggal penerbitan]</dd>
    </dl>
    <p>Dengan hormat,</p>
    <p>Sehubungan dengan pelaksanaan Sidang Komprehensif PKPA Tahap {{ $draft->schedule_snapshot['stage'] ?? 'I' }} bagi mahasiswa Program Studi Pendidikan Profesi Apoteker, kami mengundang Bapak/Ibu sebagai penguji eksternal untuk wahana {{ \App\Support\PkpaComprePolicy::domainLabel($draft->schedule_snapshot['stage'] ?? 'I') }} dengan rincian berikut.</p>
    <p><strong>Tempat:</strong> {{ $draft->schedule_snapshot['location'] }}</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Tanggal</th><th scope="col">Waktu (WIB)</th><th scope="col">Ruang</th><th scope="col">Mahasiswa</th></tr></thead>
            <tbody>
                @foreach($draft->schedule_snapshot['sessions'] as $session)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($session['date'])->locale('id')->translatedFormat('j M Y') }}</td>
                        <td>{{ $session['start'] }} - {{ $session['end'] }}</td>
                        <td>{{ $session['room'] }}</td>
                        <td>{{ $session['student'] }}
                            @if(isset($session['id']))<div class="note">{{ $sessionStates[$session['id']] ?? 'Jadwal perlu diperiksa' }}</div>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p>Demikian surat undangan ini kami sampaikan. Atas perhatian dan kesediaan Bapak/Ibu, kami ucapkan terima kasih.</p>
    <div class="signature-space">
        <p>Dekan Fakultas Farmasi,</p>
        <small>[Menunggu pengesahan]</small>
    </div>
    <p class="note">Acuan jadwal: {{ implode(' dan ', $draft->schedule_snapshot['sources']) }}. Draf ini belum memiliki nomor surat resmi, tanda tangan, atau QR validasi.</p>
</body>
</html>
