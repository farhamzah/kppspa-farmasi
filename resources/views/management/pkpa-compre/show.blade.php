@extends('layouts.app')
@section('title', 'Penilaian Penguji Komprehensif')
@section('content')
<div class="space-y-5">
    <a class="font-semibold text-cyan-700" href="{{ route('management.pkpa-compre.index', ['program_id' => $link->pkpa_program_id]) }}">Kembali ke Penguji Komprehensif</a>
    <header class="border-b border-slate-200 pb-4">
        <h1 class="text-2xl font-bold">{{ $link->examiner_name }}</h1>
        <p class="mt-1 text-slate-600">{{ $link->institution }} / {{ $link->exam_label }} / {{ $link->exam_date->format('d/m/Y') }}</p>
        <p class="mt-2 text-sm">Akses: <strong>{{ $link->revoked_at ? 'Dicabut' : ($link->isAvailable() ? 'Aktif' : 'Kedaluwarsa') }}</strong> / Batas: {{ $link->expires_at->format('d/m/Y H:i') }} WIB</p>
    </header>
    @if(session('status'))<div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-emerald-800">{{ session('status') }}</div>@endif
    @if($errors->any())<div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>@endif
    @if(session('issued_link'))
        <section class="rounded-lg border border-amber-300 bg-amber-50 p-4">
            <label for="issued-link" class="text-sm font-bold">Tautan pribadi penguji</label>
            <div class="mt-2 flex flex-wrap gap-2"><input id="issued-link" readonly value="{{ session('issued_link') }}" class="min-h-11 min-w-0 flex-1 rounded-lg border border-amber-300 bg-white px-3 text-sm"><button type="button" id="copy-link" title="Salin tautan" class="rounded-lg bg-cyan-700 px-4 py-2 font-bold text-white">Salin</button></div>
            <p class="mt-2 text-sm text-amber-900">Tautan hanya ditampilkan kali ini. Bagikan secara pribadi; pemegang tautan dapat menilai atas nama penguji.</p>
        </section>
        <script>document.getElementById('copy-link').addEventListener('click', async function () { const input = document.getElementById('issued-link'); try { await navigator.clipboard.writeText(input.value); this.textContent = 'Tersalin'; } catch (_) { input.select(); } });</script>
    @endif
    <section>
        <h2 class="mb-3 text-lg font-bold">Nilai Mahasiswa</h2>
        <div class="divide-y divide-slate-200">
        @foreach($link->scores as $score)
            <article class="py-4">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-bold">{{ $score->student_name_snapshot }}</h3><p class="text-sm text-slate-500">{{ $score->student_number_snapshot }}</p></div><div class="text-right"><strong>{{ $score->total ?? '-' }} / 100</strong><p class="text-sm {{ $score->status === 'submitted' ? 'text-emerald-700' : 'text-amber-700' }}">{{ ['draft' => 'Draf', 'submitted' => 'Final terkunci', 'correction' => 'Dalam koreksi'][$score->status] }}</p></div></div>
                <details class="mt-3"><summary class="cursor-pointer font-semibold text-cyan-700">Rincian nilai dan komentar</summary>
                    <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-2">@foreach($score->rubric_snapshot['criteria'] as $criterion)<div><dt>{{ $criterion['label'] }} ({{ $criterion['weight'] }}%)</dt><dd class="font-bold">{{ $score->scores[$criterion['code']] ?? '-' }} / 5</dd></div>@endforeach</dl>
                    <p class="mt-3 whitespace-pre-line text-sm"><strong>Kelebihan:</strong> {{ $score->strengths ?: '-' }}</p><p class="mt-2 whitespace-pre-line text-sm"><strong>Perlu ditingkatkan:</strong> {{ $score->improvements ?: '-' }}</p>
                    <p class="mt-2 text-sm">Keputusan penguji: {{ \App\Support\PkpaCompreRubric::DECISIONS[$score->decision] ?? '-' }}</p>
                </details>
                @if($score->status === 'submitted')
                    <form method="POST" action="{{ route('management.pkpa-compre.reopen', $score) }}" class="mt-3 flex flex-wrap gap-2">@csrf<input name="reason" required maxlength="1500" aria-label="Alasan koreksi {{ $score->student_name_snapshot }}" placeholder="Alasan pembukaan koreksi" class="min-h-11 min-w-0 flex-1 rounded-lg border border-slate-300 px-3"><button class="rounded-lg border border-amber-400 px-4 py-2 font-semibold text-amber-800">Buka Koreksi</button></form>
                @endif
            </article>
        @endforeach
        </div>
    </section>
    <section class="border-t border-slate-200 pt-5">
        <h2 class="mb-3 text-lg font-bold">Kelola Tautan</h2>
        <form method="POST" action="{{ route('management.pkpa-compre.replace', $link) }}" class="grid gap-3 md:grid-cols-3">@csrf
            <label class="text-sm font-semibold">Batas baru (WIB)<input name="expires_at" type="datetime-local" required class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3"></label>
            <label class="text-sm font-semibold">Alasan penggantian<input name="reason" required maxlength="1500" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3"></label>
            <button class="self-end rounded-lg border border-cyan-600 px-4 py-3 font-semibold text-cyan-800">Buat Tautan Pengganti</button>
        </form>
        @unless($link->revoked_at)
        <form method="POST" action="{{ route('management.pkpa-compre.revoke', $link) }}" class="mt-4 flex flex-wrap gap-2" onsubmit="return confirm('Cabut akses penguji? Nilai tetap tersimpan.')">@csrf<input name="reason" required maxlength="1500" aria-label="Alasan pencabutan" placeholder="Alasan pencabutan akses" class="min-h-11 min-w-0 flex-1 rounded-lg border border-slate-300 px-3"><button class="rounded-lg border border-rose-400 px-4 py-2 font-semibold text-rose-700">Cabut Tautan</button></form>
        @endunless
    </section>
    <section class="border-t border-slate-200 pt-5"><h2 class="mb-3 text-lg font-bold">Riwayat Penilaian dan Akses</h2>
        <div class="divide-y divide-slate-200">@foreach($events as $event)<details class="py-3 text-sm"><summary class="cursor-pointer">{{ $event->created_at->format('d/m/Y H:i:s') }} WIB / {{ ['issued'=>'Tautan dibuat', 'submitted'=>'Nilai difinalkan', 'draft_saved'=>'Draf disimpan', 'reopened'=>'Koreksi dibuka', 'link_replaced'=>'Tautan diganti', 'link_revoked'=>'Tautan dicabut'][$event->action] }} / {{ $event->actor_type === 'coordinator' ? 'Pengelola #'.$event->actor_user_id : 'Pemegang tautan penguji' }}{{ $event->score_id ? ' / Penilaian #'.$event->score_id : '' }}</summary>
            @if($event->reason)<p class="mt-2">{{ $event->reason }}</p>@endif
            @if($event->score_id)<div class="mt-2 grid gap-3 sm:grid-cols-2">@foreach(['before'=>'Sebelum', 'after'=>'Sesudah'] as $field=>$label)<div><strong>{{ $label }}</strong><pre class="mt-1 whitespace-pre-wrap break-words text-xs">{{ json_encode($event->$field, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>@endforeach</div>@endif
        </details>@endforeach</div>
    </section>
</div>
@endsection
