@extends('layouts.app')

@section('title','Ujian PKPA - '.config('app.name'))
@section('page_title', $compreRuns->isNotEmpty() || $compreSessions->isNotEmpty() ? 'Sidang Komprehensif' : 'Ujian PKPA')

@section('content')
<div class="space-y-5">
    @if($errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{{ $errors->first() }}</div>
    @endif

    @if($compreRuns->isNotEmpty() || $compreSessions->isNotEmpty())
        <section class="rounded-lg border border-slate-200 bg-white p-4 sm:p-6" aria-labelledby="student-compre-schedule">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold" id="student-compre-schedule">Jadwal Sidang Komprehensif</h2>
                <span class="rounded-md px-2 py-1 text-xs font-semibold {{ $compreSessions->isEmpty() ? 'bg-amber-50 text-amber-900' : 'bg-emerald-50 text-emerald-800' }}">
                    {{ $compreSessions->isEmpty() ? 'Belum tersedia' : 'Terverifikasi' }}
                </span>
            </div>
            @if($compreSessions->isEmpty())
                @if($pilotReports->count() === 1 && count($pilotReports->first()) === 3)
                    <p class="mt-2 text-sm font-semibold text-emerald-800">Tiga laporan lengkap. Menunggu pengajuan sidang oleh koordinator.</p>
                @elseif($pilotReports->isNotEmpty())
                    <p class="mt-2 text-sm text-slate-600">Lengkapi laporan yang masih kurang. PDF bertanda tangan yang sudah diunggah di Portofolio tidak perlu diunggah ulang.</p>
                @else
                    <p class="mt-2 text-sm text-slate-600">Jadwal tampil setelah koordinator memeriksa kelengkapan syarat sidang.</p>
                @endif
            @else
                <ul class="mt-3 divide-y divide-slate-200">
                    @foreach($compreSessions as $session)
                        <li class="py-3">
                            <h3 class="text-base font-bold">{{ $session->starts_at->locale('id')->translatedFormat('l, j F Y') }}</h3>
                            <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-[minmax(0,0.5fr)_minmax(0,1.5fr)]">
                                <div><dt class="font-semibold">Waktu</dt><dd class="text-slate-600 tabular-nums">{{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }} WIB</dd></div>
                                <div><dt class="font-semibold">Tempat</dt><dd class="break-words text-slate-600">{{ $session->roomLabel() }}</dd></div>
                            </dl>
                            <p class="mt-2 text-xs font-semibold text-slate-600">Tahap {{ $session->stage }} · {{ \App\Support\PkpaComprePolicy::domainLabel($session->stage) }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($compreRuns->isNotEmpty())
                <a class="mt-3 inline-flex min-h-10 items-center rounded-md border border-cyan-700 px-3 text-sm font-semibold text-cyan-800" href="#berkas-sidang">Lihat Laporan Portofolio</a>
            @endif
        </section>
    @endif

    @if($compreRuns->isNotEmpty())
        @include('student.exams.compre-documents')
    @endif

    @if(! $assignment && $compreSessions->isEmpty() && $compreRuns->isEmpty())
        <x-ui.empty-state title="Anda belum memiliki penempatan PKPA aktif." description="Pengajuan ujian tersedia setelah penempatan dan laporan akhir selesai." />
    @elseif($assignment && $compreRuns->isEmpty() && $compreSessions->isEmpty())
        @php($isReady = $examEligibility['ready'] ?? false)
        <x-ui.status-stepper :steps="[
            ['label' => 'Syarat Ujian', 'state' => $isReady ? 'done' : 'warning', 'description' => $isReady ? 'Lengkap' : 'Belum lengkap'],
            ['label' => 'Pengajuan Ujian', 'state' => $examRequest ? 'done' : 'pending', 'description' => $examRequest?->statusLabel() ?? 'Belum diajukan'],
            ['label' => 'Dijadwalkan', 'state' => $exam ? 'done' : 'pending', 'description' => $exam?->scheduleLabel() ?? 'Menunggu jadwal'],
            ['label' => 'Selesai', 'state' => $exam?->status === 'selesai' ? 'done' : 'pending', 'description' => $exam?->statusLabel() ?? 'Belum selesai'],
        ]" />

        <x-ui.card>
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase tracking-widest text-cyan-700">Kesiapan Ujian</p>
                    <h2 class="mt-1 text-2xl font-black text-slate-950">{{ $assignment->place->name }}</h2>
                    <p class="mt-1 text-sm text-slate-500">Pembimbing Dalam: {{ $assignment->internalSupervisor ? lecturer_display_name($assignment->internalSupervisor) : '-' }}</p>
                </div>
                @if($examRequest)
                    <span class="rounded-full px-3 py-1 text-xs font-bold ring-1 {{ $examRequest->statusBadgeClass() }}">{{ $examRequest->statusLabel() }}</span>
                @endif
            </div>

            <div class="mt-5 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach(($examEligibility['items'] ?? []) as $item)
                    <div class="rounded-2xl border {{ $item['ready'] ? 'border-emerald-200 bg-emerald-50/60' : 'border-amber-200 bg-amber-50/60' }} p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-black text-slate-950">{{ $item['label'] }}</p>
                                <p class="mt-1 text-xs text-slate-600">{{ $item['description'] }}</p>
                            </div>
                            <span class="rounded-full px-2.5 py-1 text-[11px] font-black {{ $item['ready'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $item['ready'] ? 'OK' : 'Belum' }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            @if(! $isReady)
                <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Pengajuan ujian dibuka setelah semua logbook PKPA tervalidasi preseptor, minimal 8 bimbingan laporan disetujui pembimbing dalam, dan laporan final disetujui kedua pembimbing.</div>
            @elseif(! $examRequest)
                <form method="POST" action="{{ route('student.pkpa-exams.submit') }}" class="mt-5 space-y-3">
                    @csrf
                    <textarea name="request_note" rows="3" placeholder="Catatan pengajuan opsional" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></textarea>
                    <button class="rounded-lg bg-cyan-700 px-4 py-2 text-sm font-bold text-white">Ajukan Ujian</button>
                </form>
            @endif

            @if($examRequest?->review_note)
                <div class="mt-5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">{{ $examRequest->review_note }}</div>
            @endif
        </x-ui.card>

        @if($exam)
            <x-ui.card>
                <h3 class="text-lg font-black text-slate-950">Jadwal Ujian</h3>
                <div class="mt-4 grid gap-4 md:grid-cols-3">
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Tanggal & Jam</p><p class="mt-1 font-bold">{{ $exam->scheduleLabel() }}</p></div>
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Mode</p><p class="mt-1 font-bold">{{ $exam->modeLabel() }}</p></div>
                    <div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Penguji</p><p class="mt-1 font-bold">{{ $exam->examinerNamesLabel() }}</p></div>
                </div>
                <p class="mt-4 text-sm text-slate-600">Lokasi: {{ $exam->room ?: '-' }} | Link: {{ $exam->meeting_link ?: '-' }}</p>
            </x-ui.card>
        @endif
    @endif
</div>
@endsection
