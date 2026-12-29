<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ ($draft->authorized_at ? 'Undangan-Penguji-' : 'DRAF-Undangan-Penguji-').\Illuminate\Support\Str::slug($draft->recipient_name).'-'.\Illuminate\Support\Str::slug(str_replace('/', '-', $draft->letter_number ?? 'belum-bernomor')) }}</title>
    <meta name="referrer" content="no-referrer">
    @vite('resources/js/compre-invitation.js')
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
        .signature-pair { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; margin: 24px 0; break-inside: avoid; }
        .signature-pair section { min-width: 0; text-align: center; }
        .signature-pair p { margin: 4px 0; }
        .signature-pair img { width: 30mm; height: 30mm; }
        .signature-role { min-height: 3em; }
        .assessment-access { break-inside: avoid; border: 1px solid #aab8c1; padding: 12px; margin: 14px 0; display: flex; gap: 16px; align-items: center; }
        .assessment-access img { width: 38mm; height: 38mm; }
        .assessment-copy { min-width: 0; flex: 1; }
        .assessment-url { overflow-wrap: anywhere; font-size: 9pt; }
        .private-note { font: 700 9pt/1.4 Arial, sans-serif; }
        @media (max-width: 480px) { .assessment-access { flex-direction: column; align-items: flex-start; } }
        @media screen and (max-width: 600px) { .table-wrap table { min-width: 640px; } }
        .signature-space small { display: block; margin-top: 36px; }
        .assessment-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 8px; }
        @page { size: A4 portrait; margin: 12mm 14mm; }
        @media print {
            .toolbar { display: none !important; }
            body { margin: 0; padding: 0; max-width: none; font-size: 10pt; line-height: 1.2; }
            body > p { margin: 6px 0; }
            .letter-title { margin: 8px 0; }
            .letter-address { margin-bottom: 7px; row-gap: 2px; }
            .table-wrap { overflow: visible; }
            th, td { padding: 4px 5px; font-size: 9pt; }
            tr { break-inside: avoid; }
            .assessment-access { padding: 5px; margin: 6px 0; gap: 6px; }
            .assessment-access img { width: 27mm; height: 27mm; }
            .assessment-copy p { margin: 3px 0; }
            .assessment-url { display: none; }
            .note, .private-note { font-size: 7.5pt; line-height: 1.2; }
            .signature-pair { margin: 9px 0; gap: 18px; }
            .signature-pair img { width: 25mm; height: 25mm; }
            .signature-pair p { margin: 2px 0; }
            .signature-role { min-height: 2.5em; }
        }
    </style>
</head>
<body>
    <p class="toolbar">
        <a href="{{ $backUrl ?? route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $draft->pkpa_program_id, 'recipient_type' => $draft->isInternal() ? 'internal' : 'external'] + request()->only('q')) }}">{{ ($readOnly ?? false) ? 'Kembali ke Jadwal Sidang' : 'Kembali ke Surat Undangan' }}</a>
        <button type="button" data-print-invitation disabled onclick="window.print()">Cetak / Simpan PDF</button>
        <noscript>Aktifkan JavaScript untuk QR. Tautan teks tetap dapat dipakai; cetak melalui menu browser.</noscript>
    </p>
    @if(session('status'))<p class="toolbar" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p class="toolbar" role="alert">{{ $errors->first() }}</p>@endif
    @if($draft->authorized_at)
        <div class="toolbar"><strong>SUDAH DISAHKAN: {{ $draft->letter_number }}</strong></div>
        @unless($readOnly ?? false)
        <details class="toolbar" id="batalkan-pengesahan" open>
            <summary>Batalkan Pengesahan untuk Revisi</summary>
            <form method="POST" action="{{ route('management.pkpa-compre.invitation-drafts.cancel', $draft) }}">
                @csrf
                <label>Alasan pembatalan <input name="reason" required minlength="5" maxlength="1000" value="Perbaikan jabatan dan tata letak pengesahan"></label>
                <label><input type="checkbox" name="confirm" value="1" required> Batalkan surat ini dan nonaktifkan QR validasi lamanya.</label>
                <button type="submit">Batalkan Pengesahan</button>
            </form>
        </details>
        @endunless
    @endif
    @if(!$draft->authorized_at && !($readOnly ?? false) && count($draft->schedule_snapshot['sessions'] ?? []))
        <form class="toolbar" method="POST" action="{{ route('management.pkpa-compre.invitation-drafts.authorize', $draft) }}">
            @csrf
            <label><input type="checkbox" name="confirm" value="1" required> Saya telah memeriksa penerima dan jadwal. Terbitkan tanggal 22 Desember 2026.</label>
            <button type="submit">Sahkan dan Terbitkan</button>
        </form>
    @endif
    <header>
        @include('management.pkpa-compre.letterhead')
        <div class="letter-title">
            <h1>SURAT UNDANGAN</h1>
            <p>Nomor: {{ $draft->letter_number ?? '[diisi setelah pengesahan]' }}</p>
            @unless($draft->authorized_at)<p class="draft-label">DRAF / BELUM DISAHKAN</p>@endunless
        </div>
    </header>
    <dl class="letter-address">
        <dt>Yth.</dt><dd>{{ $draft->recipient_name }}</dd>
        <dt>Dari</dt><dd>Dekan Fakultas Farmasi</dd>
        <dt>Perihal</dt><dd>Undangan Menguji Sidang Komprehensif PKPA</dd>
        <dt>Tanggal surat</dt><dd>{{ $draft->issued_on ? $draft->issued_on->locale('id')->translatedFormat('j F Y') : '22 Desember 2026 (rencana)' }}</dd>
    </dl>
    <p>Dengan hormat,</p>
    <p>Sehubungan dengan pelaksanaan Sidang Komprehensif PKPA Tahap {{ $draft->schedule_snapshot['stage'] ?? 'I' }} bagi mahasiswa Program Studi Profesi Apoteker, kami mengundang Bapak/Ibu sebagai {{ $draft->isInternal() ? 'penguji internal / ketua sidang sesuai penugasan' : 'penguji eksternal' }} untuk wahana {{ \App\Support\PkpaComprePolicy::domainLabel($draft->schedule_snapshot['stage'] ?? 'I') }} dengan rincian berikut.</p>
    <p><strong>Tempat:</strong> {{ $draft->schedule_snapshot['location'] }}</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Tanggal</th><th scope="col">Waktu (WIB)</th><th scope="col">Ruang</th><th scope="col">Mahasiswa</th>@if($draft->isInternal())<th scope="col">Penugasan</th>@endif</tr></thead>
            <tbody>
                @foreach($draft->schedule_snapshot['sessions'] as $session)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($session['date'])->locale('id')->translatedFormat('j M Y') }}</td>
                        <td>{{ $session['start'] }} - {{ $session['end'] }}</td>
                        <td>{{ $session['room'] }}</td>
                        <td>{{ $session['student'] }}
                            @if(!$draft->authorized_at && isset($session['id']))<div class="note">{{ $sessionStates[$session['id']] ?? 'Jadwal perlu diperiksa' }}</div>@endif
                        </td>
                        @if($draft->isInternal())<td>{{ $session['role'] }}</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p>Demikian surat undangan ini kami sampaikan. Atas perhatian dan kesediaan Bapak/Ibu, kami ucapkan terima kasih.</p>
    @if($draft->isInternal())
        <p class="note">Jadwal, portofolio, dan penilaian: <a href="{{ route('pkpa-compre.internal.index') }}">Buka Sidang Komprehensif</a> (masuk dengan akun Penguji).</p>
    @else
    <div class="assessment-list">
    @forelse($assessmentLinks as $assessmentLink)
        <section class="assessment-access">
            <div>
                <img hidden data-assessment-qr="{{ $assessmentLink->shareUrl() }}" alt="QR akses penilaian penguji">
                <p class="note">Menyiapkan QR...</p>
            </div>
            <div class="assessment-copy">
                <strong>Akses Penilaian Penguji</strong>
                <p class="note">Penugasan {{ $assessmentLink->exam_date->format('d/m/Y') }}. Berlaku sampai {{ $assessmentLink->expires_at->format('d/m/Y H:i') }} WIB.</p>
                <a href="{{ $assessmentLink->shareUrl() }}" rel="noreferrer">Buka Penilaian</a>
                <p class="assessment-url">{{ $assessmentLink->shareUrl() }}</p>
                <p class="private-note">Khusus penerima undangan. Jangan teruskan PDF atau tautan ini kepada pihak lain. QR ini untuk akses penilaian, bukan validasi surat.</p>
            </div>
        </section>
    @empty
        <p class="note">Tautan penilaian belum tersedia untuk surat ini. Koordinator perlu memeriksa penugasan dan tautan aktif penguji sebelum membagikan undangan.</p>
    @endforelse
    </div>
    @endif
    @if(!$draft->authorized_at || isset($draft->authorization_snapshot['head_of_program']))
        <div class="signature-pair">
            @foreach(['head_of_program' => ['Ketua Program Studi Profesi Apoteker', 'apt. Andi Nurzakiah Amal, M.Farm.'], 'dean' => ['Dekan Fakultas Farmasi', 'Dr. apt. Anggun Hari Kusumawati, S.Farm., M.Si.']] as $role => [$label, $name])
                <section>
                    <p class="signature-role">{{ $label }},</p>
                    @if($draft->authorized_at)
                        <img hidden data-assessment-qr="{{ route('pkpa-compre.invitation.verify', ['code' => $draft->verification_code, 'signer' => $role]) }}" data-qr-label="QR Validasi Surat - {{ $label }}" alt="QR validasi {{ $label }}">
                        <p class="note">Menyiapkan QR validasi...</p>
                    @else
                        <p style="height:30mm" class="note">[QR setelah pengesahan]</p>
                    @endif
                    <p><strong>{{ $draft->authorization_snapshot[$role] ?? $name }}</strong></p>
                </section>
            @endforeach
        </div>
    @else
    <div class="signature-space">
        @if($draft->authorized_at)
            <p>Koordinator PKPA,</p>
            <p><strong>{{ $draft->authorization_snapshot['coordinator'] }}</strong></p>
            <p>Dekan Fakultas Farmasi,</p>
            <p><strong>{{ $draft->authorization_snapshot['dean'] }}</strong></p>
            <img hidden style="width:30mm;height:30mm" data-assessment-qr="{{ route('pkpa-compre.invitation.verify', $draft->verification_code) }}" data-qr-label="QR Validasi Surat" alt="QR validasi penerbitan surat">
            <p class="note">Menyiapkan QR validasi...</p>
            <a class="note" href="{{ route('pkpa-compre.invitation.verify', $draft->verification_code) }}">Validasi penerbitan surat</a>
        @else
            <p>Dekan Fakultas Farmasi,</p>
            <small>[Menunggu pengesahan]</small>
        @endif
    </div>
    @endif
    @if(!($readOnly ?? false) && count($draft->authorization_history ?? []))
        <details class="toolbar"><summary>Riwayat pembatalan ({{ count($draft->authorization_history) }})</summary>
            @foreach($draft->authorization_history as $entry)<p>{{ $entry['letter_number'] }}: {{ $entry['reason'] }} ({{ $entry['cancelled_at'] }})</p>@endforeach
        </details>
    @endif
    <p class="note">Acuan jadwal: {{ implode(' dan ', $draft->schedule_snapshot['sources']) }}.
        @if($draft->authorized_at)
            Diterbitkan melalui pengelola Koordinator PKPA. Pengesahan tercatat {{ $draft->authorized_at->format('d/m/Y H:i') }} WIB. QR validasi bukan tanda tangan elektronik tersertifikasi.
        @else
            Draf ini belum memiliki nomor surat resmi, tanda tangan, atau QR validasi.
        @endif
    </p>
</body>
</html>
