<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>DRAF-Undangan-Internal-{{ \Illuminate\Support\Str::slug($session->internalScores->pluck('assessor_name_snapshot')->unique()->implode('-')) }}-Sesi-{{ $session->id }}</title>
    <style>
        body { color: #111; font: 12pt/1.36 "Times New Roman", Georgia, serif; margin: 1.5rem auto; max-width: 43rem; padding: 0 1rem; }
        header { text-align: center; margin-bottom: 1rem; }
        h1 { font-size: 13pt; text-decoration: underline; margin: 18px 0 4px; }
        .draft-label { font: 700 9pt/1.3 Arial, sans-serif; color: #862e22; }
        dl { display: grid; grid-template-columns: minmax(7rem, 10rem) minmax(0, 1fr); gap: .4rem .75rem; }
        dt { font-weight: bold; } dd { margin: 0; overflow-wrap: anywhere; }
        .signature-pair { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; margin: 24px 0; break-inside: avoid; text-align: center; }
        .signature-role { min-height: 3em; }
        .signature-placeholder { height: 30mm; }
        .note { color: #414a57; font-size: 9pt; }
        .toolbar { display: flex; flex-wrap: wrap; gap: .75rem; }
        @page { size: A4 portrait; margin: 12mm 14mm; }
        @media print {
            .toolbar { display: none; } body { margin: 0; padding: 0; max-width: none; font-size: 10pt; line-height: 1.2; }
            body > p { margin: 6px 0; } dl { gap: 3px 10px; margin: 8px 0; }
            .signature-pair { margin: 10px 0; } .signature-placeholder { height: 25mm; }
        }
    </style>
</head>
<body>
    <p class="toolbar"><a href="{{ $backUrl ?? route('management.pkpa-compre.sessions.show', $session) }}">Kembali ke Jadwal</a> <button type="button" onclick="window.print()">Cetak / Simpan PDF Draf</button></p>
    <header>
        @include('management.pkpa-compre.letterhead')
        <h1>SURAT UNDANGAN</h1>
        <p>Nomor: [diisi setelah pengesahan]</p>
        <strong class="draft-label">DRAF / BELUM DITERBITKAN</strong>
    </header>
    <dl>
        <dt>Yth.</dt><dd>Ketua Sidang dan Penguji Internal</dd>
        <dt>Dari</dt><dd>Dekan Fakultas Farmasi</dd>
        <dt>Perihal</dt><dd>Undangan Menguji Sidang Komprehensif PKPA</dd>
        <dt>Tanggal surat</dt><dd>22 Desember 2026 (rencana)</dd>
    </dl>
    <p>Dengan hormat,</p>
    <p>Kami mengundang Bapak/Ibu untuk menghadiri Sidang Komprehensif PKPA Tahap {{ $session->stage }} dengan rincian berikut.</p>
    <dl>
        <dt>Mahasiswa</dt><dd>{{ $session->externalScore->student_name_snapshot }} ({{ $session->externalScore->student_number_snapshot }})</dd>
        <dt>Tanggal</dt><dd>{{ $session->starts_at->locale('id')->isoFormat('dddd, D MMMM YYYY') }}</dd>
        <dt>Waktu</dt><dd>{{ $session->starts_at->format('H:i') }} - {{ $session->ends_at->format('H:i') }} WIB</dd>
        <dt>Tempat</dt><dd>{{ $session->roomLabel() }}</dd>
        @php($panel = $session->internalScores->keyBy('panel_slot'))
        @php($allDomains = $session->external_domain === \App\Support\PkpaComprePolicy::ALL_DOMAINS)
        @foreach(\App\Support\PkpaComprePolicy::slots($session) as $slot => $label)
            <dt>{{ $allDomains ? $label : 'Penguji '.$label }}</dt><dd>{{ $slot === $session->external_domain ? $session->externalScore->examinerLink->examiner_name : $panel[$slot]->assessor_name_snapshot }}</dd>
        @endforeach
        @if($allDomains)<dt>Cakupan penguji</dt><dd>{{ \App\Support\PkpaComprePolicy::domainLabel($session->stage) }}</dd>@endif
        <dt>Ketua Sidang / Pembimbing</dt><dd>{{ $panel['chair']->assessor_name_snapshot }}</dd>
    </dl>
    <p>Demikian kami sampaikan. Atas perhatian Bapak/Ibu, kami ucapkan terima kasih.</p>
    <div class="signature-pair">
        <section>
            <p class="signature-role">Ketua Program Studi Profesi Apoteker,</p>
            <p class="signature-placeholder note">[Menunggu pengesahan]</p>
            <strong>apt. Andi Nurzakiah Amal, M.Farm.</strong>
        </section>
        <section>
            <p class="signature-role">Dekan Fakultas Farmasi,</p>
            <p class="signature-placeholder note">[Menunggu pengesahan]</p>
            <strong>Dr. apt. Anggun Hari Kusumawati, S.Farm., M.Si.</strong>
        </section>
    </div>
    <p class="note">Draf ini belum memiliki nomor surat resmi atau QR validasi pengesahan.</p>
</body>
</html>
