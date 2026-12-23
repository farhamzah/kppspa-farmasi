<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Draf Undangan Sidang Komprehensif PKPA</title>
    <style>
        body { font: 1rem/1.5 Georgia, serif; margin: 2rem auto; max-width: 42rem; padding: 0 1rem; color: #17212b; }
        header { text-align: center; margin-bottom: 1rem; }
        dt { font-weight: bold; } dd { margin: 0 0 .6rem; }
        @media print { .toolbar { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <p class="toolbar"><a href="{{ route('management.pkpa-compre.sessions.show', $session) }}">Kembali ke Rekap</a> <button type="button" onclick="window.print()">Cetak Draf</button></p>
    <header>
        @include('management.pkpa-compre.letterhead')
        <h1>Undangan Sidang Komprehensif PKPA</h1>
        <strong>DRAF / BELUM DITERBITKAN</strong>
    </header>
    <p>Nomor: [diisi setelah persetujuan]</p>
    <p>Yth. Ketua Sidang dan Para Penguji<br>di tempat</p>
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
    <p>Karawang, [tanggal penerbitan]<br>[Penandatangan berwenang]</p>
</body>
</html>
