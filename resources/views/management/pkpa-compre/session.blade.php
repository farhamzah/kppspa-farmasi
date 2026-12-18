@extends('layouts.app')
@section('title', 'Rekap Sidang Komprehensif')
@section('content')
@php
    $domains = \App\Support\PkpaComprePolicy::DOMAINS;
    $panel = $session->internalScores->keyBy('panel_slot')->put($session->external_domain, $session->externalScore);
@endphp
<div class="space-y-5">
    <a class="font-semibold text-cyan-800" href="{{ route('management.pkpa-compre.sessions.index', ['program_id' => $session->externalScore->examinerLink->pkpa_program_id]) }}">Kembali ke Jadwal</a>
    <section class="bg-white p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4">
            <div><h2 class="text-xl font-bold">{{ $session->externalScore->student_name_snapshot }}</h2><p class="text-sm">{{ $session->externalScore->student_number_snapshot }} / {{ $session->room }}</p>
            <p class="text-sm text-slate-600">{{ $session->starts_at->format('d/m/Y H:i') }} - {{ $session->ends_at->format('H:i') }} WIB</p></div>
            <a class="rounded-lg border border-cyan-700 px-3 py-2 text-sm font-bold text-cyan-800" href="{{ route('management.pkpa-compre.sessions.invitation', $session) }}">Pratinjau Undangan</a>
        </div>
        @if($errors->any())<p role="alert" class="mt-3 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
        <div class="border-b border-slate-200 py-4">
            <h3 class="font-bold">Rekap Nilai Sidang</h3>
            @if($summary)
                <p class="mt-2 text-2xl font-bold text-cyan-800">{{ number_format($summary['numeric'], 2, ',', '.') }} / {{ $summary['letter'] }}</p>
                <p class="text-sm text-slate-700">Rata-rata tiga penguji {{ number_format($summary['examiner_average'], 2, ',', '.') }} (60%) / Pembimbing {{ $panel['chair']->total }} (40%) / Angka mutu {{ str_replace('.', ',', $summary['points']) }}</p>
            @else
                <p class="mt-2 text-sm text-amber-800">Menunggu empat nilai final.</p>
            @endif
        </div>
        <div class="divide-y divide-slate-200">
            @foreach($domains + ['chair' => 'Ketua Sidang / Pembimbing'] as $slot => $label)
                @php($score = $panel[$slot])
                <article class="py-4">
                    <div class="flex flex-wrap justify-between gap-2">
                        <div><h3 class="font-bold">{{ $label }} @if($slot !== 'chair') / {{ $slot === $session->external_domain ? 'Eksternal' : 'Internal' }} @endif</h3>
                            <p class="text-sm">{{ $score->assessor_name_snapshot ?? $session->externalScore->examinerLink->examiner_name }}</p></div>
                        <p class="text-sm">{{ ['draft' => 'Draf', 'correction' => 'Dalam koreksi', 'submitted' => 'Final terkunci'][$score->status] }} / {{ $score->status === 'submitted' ? $score->total : '-' }}</p>
                    </div>
                    @if($score->status === 'submitted')
                        <form method="POST" action="{{ route('management.pkpa-compre.reopen', $score) }}" class="mt-2 flex flex-wrap gap-2">
                            @csrf
                            <input name="reason" required maxlength="1500" aria-label="Alasan koreksi {{ $label }}" placeholder="Alasan koreksi" class="min-h-10 min-w-0 flex-1 rounded-lg border border-slate-300 px-3">
                            <button class="rounded-lg border border-amber-400 px-3 py-2 text-sm font-semibold text-amber-800">Buka Koreksi</button>
                        </form>
                    @endif
                    <details class="mt-2 text-sm">
                        <summary class="cursor-pointer font-semibold text-cyan-800">Rincian dan Riwayat</summary>
                        <ul class="mt-2 space-y-1">
                            @foreach($score->rubric_snapshot['criteria'] as $criterion)
                                <li>{{ $criterion['label'] }}: {{ $score->scores[$criterion['code']] ?? '-' }}</li>
                            @endforeach
                        </ul>
                        <p class="mt-2 whitespace-pre-line">Kelebihan: {{ $score->strengths ?: '-' }}</p>
                        <p class="mt-2 whitespace-pre-line">Perlu ditingkatkan: {{ $score->improvements ?: '-' }}</p>
                        <p class="mt-2">Keputusan penilai: {{ \App\Support\PkpaCompreRubric::DECISIONS[$score->decision] ?? '-' }}</p>
                        @foreach($score->events as $event)
                            <p class="mt-2 text-slate-600">{{ $event->created_at->format('d/m/Y H:i') }} / {{ ['submitted'=>'Nilai difinalkan', 'draft_saved'=>'Draf disimpan', 'reopened'=>'Koreksi dibuka'][$event->action] ?? $event->action }} / {{ $event->before['total'] ?? '-' }} ke {{ $event->after['total'] ?? '-' }} {{ $event->reason }}</p>
                        @endforeach
                    </details>
                </article>
            @endforeach
        </div>
    </section>
</div>
@endsection
