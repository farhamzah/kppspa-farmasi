<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Validasi Undangan PKPA</title>
<style>body{font:16px/1.6 Arial,sans-serif;max-width:700px;margin:40px auto;padding:20px;color:#17212b}dt{font-weight:bold}dd{margin:0 0 16px;overflow-wrap:anywhere}h1{font-size:24px;color:#006b73}</style></head>
<body><h1>Undangan PKPA Terdaftar</h1>
<dl><dt>Nomor surat</dt><dd>{{ $letter->letter_number }}</dd><dt>Tanggal surat</dt><dd>{{ $letter->issued_on->format('d/m/Y') }}</dd><dt>Penerima</dt><dd>{{ $letter->recipient_name }}</dd><dt>{{ isset($letter->authorization_snapshot['head_of_program']) ? 'Ketua Program Studi Pendidikan Profesi Apoteker' : 'Koordinator PKPA' }}</dt><dd>{{ $letter->authorization_snapshot['head_of_program'] ?? $letter->authorization_snapshot['coordinator'] }}</dd><dt>Dekan Fakultas Farmasi</dt><dd>{{ $letter->authorization_snapshot['dean'] }}</dd><dt>Waktu penerbitan tercatat</dt><dd>{{ $letter->authorized_at->format('d/m/Y H:i:s') }} WIB</dd></dl>
@if(in_array(request('signer'), ['head_of_program', 'dean'], true))<p>QR blok: {{ request('signer') === 'dean' ? 'Dekan Fakultas Farmasi' : 'Ketua Program Studi Pendidikan Profesi Apoteker' }}.</p>@endif
<p>Surat diterbitkan melalui pengelola Koordinator PKPA. Halaman ini memverifikasi pencatatan penerbitan surat di SAFA, bukan tanda tangan elektronik tersertifikasi atau persetujuan akun Dekan secara terpisah.</p>
</body></html>
