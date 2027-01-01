@extends('layouts.app')
@section('title', 'Rekap Sidang Komprehensif')
@section('page_title', 'Detail Sidang Komprehensif')
@section('content')
@php
    $domains = \App\Support\PkpaComprePolicy::domains($session->stage);
    $slots = \App\Support\PkpaComprePolicy::slots($session);
    $allDomains = $session->external_domain === \App\Support\PkpaComprePolicy::ALL_DOMAINS;
    $checks = \App\Support\PkpaComprePolicy::CHECKS;
    $confirmed = \App\Support\PkpaComprePolicy::confirmedChecks($session);
    $verified = isset($session->eligibility_snapshot['verified_at']);
    $readyToSubmit = $portfolioOnly && count($uploaded) === count($domains) && ! $missingDocuments && ! $blocker && ! $verified;
    $statusLabel = $portfolioOnly
        ? ($verified ? 'Jadwal Tampil' : ($readyToSubmit ? 'Siap Diajukan' : 'Draf'))
        : ($verified ? 'Terverifikasi' : 'Menunggu Verifikasi');
    $panel = $session->internalScores->keyBy('panel_slot')->put($session->external_domain, $session->externalScore);
@endphp
<div class="space-y-5">
    <a class="text-sm font-semibold text-cyan-800" href="{{ route('management.pkpa-compre.sessions.index', ['program_id' => $session->externalScore->examinerLink->pkpa_program_id] + request()->only('stage', 'q', 'date', 'status', 'page')) }}">Kembali ke Jadwal</a>
    <section class="rounded-lg border border-slate-200 bg-white p-4 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 pb-4">
            <div class="min-w-0">
                <h2 class="break-words text-xl font-bold">{{ $session->externalScore->student_name_snapshot }}</h2>
                <p class="mt-1 break-all text-sm text-slate-600">Tahap {{ $session->stage }} · {{ $session->externalScore->student_number_snapshot }}</p>
            </div>
            <span class="rounded-md px-2 py-1 text-xs font-bold {{ $verified || $readyToSubmit ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }}">{{ $statusLabel }}</span>
        </div>
        <div class="grid gap-4 border-b border-slate-200 py-4 md:grid-cols-2">
            <div class="min-w-0">
                <h3 class="font-bold">Waktu dan Tempat</h3>
                <p class="mt-2 text-sm font-semibold">{{ $session->starts_at->locale('id')->translatedFormat('l, j F Y') }}</p>
                <p class="text-sm tabular-nums">{{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }} WIB</p>
                <p class="mt-1 break-words text-sm text-slate-600">{{ $session->roomLabel() }}</p>
            </div>
            <div class="min-w-0">
                <h3 class="font-bold">Tim Sidang</h3>
                <dl class="mt-2 space-y-1 text-sm">
                    @foreach(['chair' => 'Ketua Sidang'] + $slots as $slot => $label)
                        <div class="grid gap-x-2 sm:grid-cols-[minmax(0,0.9fr)_minmax(0,1.2fr)]">
                            <dt class="text-slate-600">{{ $label }}@if(!$allDomains && $slot !== 'chair') / {{ $slot === $session->external_domain ? 'Eksternal' : 'Internal' }}@endif</dt>
                            <dd class="break-words font-semibold">{{ $panel->get($slot)?->assessor_name_snapshot ?? ($slot === $session->external_domain ? $session->externalScore->examinerLink->examiner_name : 'Belum tersedia') }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>
        <nav class="flex flex-wrap gap-x-5 gap-y-2 border-b border-slate-200 py-3 text-sm font-semibold text-cyan-800" aria-label="Bagian detail sidang">
            <a class="underline" href="#eligibility-heading">Syarat Sidang</a>
            <a class="underline" href="#rekap-nilai">Rekap Nilai</a>
            <a class="underline" href="{{ route('management.pkpa-compre.sessions.invitation', $session) }}">Pratinjau Undangan Sesi</a>
        </nav>
        @if($errors->any())<p role="alert" class="mt-3 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
        @if(session('status'))
            <div role="status" class="my-3 border-l-4 border-cyan-700 bg-cyan-50 p-3 text-sm">
                <p>{{ session('status') }}</p>
                <div class="mt-2 flex flex-wrap gap-4 font-semibold text-cyan-800">
                    <a class="underline" href="{{ route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $session->enrollment->pkpa_program_id, 'recipient_type' => 'internal']) }}">Undangan Internal</a>
                    <a class="underline" href="{{ route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $session->enrollment->pkpa_program_id]) }}">Undangan Eksternal</a>
                    <a class="underline" href="{{ route('management.pkpa-compre.index', ['program_id' => $session->enrollment->pkpa_program_id]) }}">Tautan Penguji Eksternal</a>
                </div>
            </div>
        @endif
        <div class="border-b border-slate-200 py-4">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h3 class="font-bold" id="eligibility-heading">{{ $portfolioOnly ? 'Laporan Portofolio per Wahana' : 'Verifikasi Syarat Sidang' }}</h3>
                <span class="text-sm font-semibold {{ $verified || $readyToSubmit ? 'text-emerald-800' : 'text-amber-800' }}">
                    @if($portfolioOnly)
                        {{ count($uploaded) }}/{{ count($domains) }} laporan
                    @else
                        {{ $verified ? 'Terverifikasi' : 'Draf' }} / {{ count($confirmed) }} dari {{ count($checks) }}
                    @endif
                </span>
            </div>
            <ul class="mt-3 divide-y divide-slate-200 text-sm">
                @foreach($domains as $code => $venue)
                    @php($run = $runs->get($code))
                    <li class="grid gap-1 py-2 sm:grid-cols-[10rem_1fr]">
                        <span class="font-semibold">{{ $venue }}</span>
                        @if(isset($scans[$code]))
                            <a class="break-all text-cyan-800 underline" href="{{ route('pkpa-signed-documents.show', $scans[$code]) }}">PDF bertanda tangan: {{ $scans[$code]->download_filename }}</a>
                        @elseif($version = $run?->rotationReport?->currentVersion)
                            @if(! $portfolioOnly || isset($uploaded[$code]))
                                <a class="break-all text-cyan-800 underline" href="{{ route('management.pkpa-compre.report.download', $version) }}">{{ $version->original_filename }}</a>
                            @else
                                <span class="text-amber-800">Berkas belum tersedia. Periksa unggahan.</span>
                            @endif
                        @else
                            <span class="text-slate-600">Laporan portofolio belum ada</span>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($portfolioOnly)
                @if($readyToSubmit)
                    <form method="POST" action="{{ route('management.pkpa-compre.sessions.verify-eligibility', $session) }}" class="mt-3">
                        @csrf
                        <button name="intent" value="submit" class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Ajukan Sidang</button>
                    </form>
                @elseif(! $verified && $blocker)
                    <p class="mt-2 text-sm text-amber-800">{{ $blocker }}</p>
                @endif
                @if($session->stage === 'II')
                    <div class="mt-4 border-t border-slate-200 pt-4">
                        <h4 class="text-sm font-bold">IA Sidang II</h4>
                        @if($iaDocument && $iaDocument->available())
                            <a class="mt-2 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('pkpa-compre.ia.show', $iaDocument) }}">{{ $iaDocument->download_filename }}</a>
                        @else
                            <p class="mt-2 text-sm text-amber-800">{{ $verified ? 'Berkas IA belum tercatat; pengesahan lama tetap berlaku.' : 'IA belum diunggah' }}</p>
                        @endif
                        @if(! $verified)
                            @include('student.exams.ia-upload', ['iaEnrollmentId' => $session->pkpa_enrollment_id])
                        @endif
                    </div>
                @else
                <form method="POST" action="{{ route('management.pkpa-compre.sessions.verify-eligibility', $session) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-200 pt-4">
                    @csrf
                    <label class="text-sm font-semibold">Status IA <span class="font-normal text-slate-600">(tidak menahan pengajuan)</span>
                        <select name="ia" class="mt-1 block min-h-10 w-full rounded-md border-slate-300 text-sm">
                            <option value="0" @selected(! isset($confirmed['ia']))>Belum diverifikasi</option>
                            <option value="1" @selected(isset($confirmed['ia']))>Sudah diserahkan</option>
                        </select>
                    </label>
                    <button name="intent" value="save-ia" class="min-h-10 rounded-md border border-slate-300 px-3 text-sm font-semibold">Simpan Status IA</button>
                </form>
                @endif
            @elseif($verified)
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-700">
                    @foreach($checks as $label)<li>{{ $label }}</li>@endforeach
                </ul>
            @else
                @if(count($confirmed) === count($checks))
                    <p class="mt-2 text-sm text-amber-800" role="status">Syarat lengkap, tetapi jadwal belum tampil. Periksa status peserta, waktu sidang, dan masa berlaku tautan penguji eksternal.</p>
                @endif
                <form method="POST" action="{{ route('management.pkpa-compre.sessions.verify-eligibility', $session) }}" class="mt-3 space-y-3">
                    @csrf
                    <fieldset aria-labelledby="eligibility-heading" class="grid gap-3 md:grid-cols-2">
                        @foreach($checks as $key => $label)
                            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="checks[{{ $key }}]" value="1" @checked(old('checks.'.$key, $confirmed[$key] ?? false)) class="mt-1 shrink-0 accent-cyan-700">{{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <button class="rounded-lg bg-cyan-700 px-4 py-2 text-sm font-bold text-white">Simpan Verifikasi</button>
                </form>
            @endif
        </div>
        <div id="rekap-nilai" class="scroll-mt-4 border-b border-slate-200 py-4">
            <h3 class="font-bold">Rekap Nilai Sidang</h3>
            @if($summary)
                <p class="mt-2 text-2xl font-bold text-cyan-800">{{ number_format($summary['numeric'], 2, ',', '.') }} / {{ $summary['letter'] }}</p>
                <p class="text-sm text-slate-700">Rata-rata tiga penguji {{ number_format($summary['examiner_average'], 2, ',', '.') }} (60%) / Ketua sidang {{ $panel['chair']->total }} (40%) / Angka mutu {{ str_replace('.', ',', $summary['points']) }}</p>
            @else
                <p class="mt-2 text-sm text-amber-800">Menunggu empat nilai final.</p>
            @endif
        </div>
        <div class="divide-y divide-slate-200">
            @if($allDomains)<p class="pt-4 text-sm text-slate-700">Cakupan ketiga penguji: {{ \App\Support\PkpaComprePolicy::domainLabel($session->stage) }}</p>@endif
            @foreach($slots + ['chair' => 'Ketua Sidang'] as $slot => $label)
                @php($score = $panel[$slot])
                <article class="py-4">
                    <div class="flex flex-wrap justify-between gap-2">
                        <div><h3 class="font-bold">{{ $label }} @if(!$allDomains && $slot !== 'chair') / {{ $slot === $session->external_domain ? 'Eksternal' : 'Internal' }} @endif</h3>
                            <p class="text-sm">{{ $score->assessor_name_snapshot ?? $session->externalScore->examinerLink->examiner_name }}</p></div>
                        <p class="text-sm">{{ ['draft' => 'Draf', 'correction' => 'Dalam koreksi', 'submitted' => 'Final terkunci'][$score->status] }} / {{ $score->status === 'submitted' ? $score->total : '-' }}</p>
                    </div>
                    @include('management.pkpa-compre.replace-assessor', ['isExternal' => $slot === $session->external_domain])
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
                            @if($event->action === 'assessor_replaced')
                                <p class="mt-2 text-slate-600">{{ $event->created_at->format('d/m/Y H:i') }} / Penggantian penilai: {{ $event->before['name'] }} menjadi {{ $event->after['name'] }} / {{ $event->reason }}</p>
                                @if($exception = $event->after['conflict_exception'] ?? null)
                                    <div class="mt-2 border-l-4 border-amber-400 pl-3 text-amber-900">
                                        <p class="font-semibold">Pengecualian bentrok disetujui: {{ $exception['approved_name'] }} / {{ \Illuminate\Support\Carbon::parse($exception['approved_at'])->format('d/m/Y H:i') }} WIB</p>
                                        @foreach(($exception['conflicts'] ?? []) as $conflict)
                                            <p>Jadwal bentrok: {{ $conflict['student'] }} / {{ $conflict['room'] }}.</p>
                                        @endforeach
                                        @if(isset($exception['actual_departure'], $exception['actual_arrival']))
                                            <p>Sidang asal: {{ $exception['student'] }} / {{ $exception['room'] }}.</p>
                                            <p>Keluar: {{ \Illuminate\Support\Carbon::parse($exception['actual_departure'])->format('d/m/Y H:i') }} WIB. Masuk: {{ \Illuminate\Support\Carbon::parse($exception['actual_arrival'])->format('d/m/Y H:i') }} WIB.</p>
                                        @endif
                                        <p>{{ $exception['reason'] }}</p>
                                    </div>
                                @endif
                                @continue
                            @endif
                            <p class="mt-2 text-slate-600">{{ $event->created_at->format('d/m/Y H:i') }} / {{ ['submitted'=>'Nilai difinalkan', 'draft_saved'=>'Draf disimpan', 'reopened'=>'Koreksi dibuka'][$event->action] ?? $event->action }} / {{ $event->before['total'] ?? '-' }} ke {{ $event->after['total'] ?? '-' }} {{ $event->reason }}</p>
                        @endforeach
                    </details>
                </article>
            @endforeach
        </div>
    </section>
</div>
@endsection
