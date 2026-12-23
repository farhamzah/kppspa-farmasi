@extends('layouts.app')
@section('title', 'Jadwal Sidang Komprehensif')
@section('page_title', 'Jadwal Sidang Komprehensif')
@section('content')
@php
    $programQuery = $programId ? ['program_id' => $programId] : [];
    $viewQuery = $programQuery + array_filter($filters, fn ($value) => filled($value));
    $tabsQuery = \Illuminate\Support\Arr::except($viewQuery, ['status']);
    $currentStatus = $filters['status'] ?? 'all';
    $totalChecks = count(\App\Support\PkpaComprePolicy::CHECKS);
    $readyIds = $progress->filter(fn ($item) => $item['ready'])->keys();
@endphp
<div class="space-y-5">
    <x-pkpa.evaluation-nav />
    <x-pkpa.compre-nav :program-id="$programId" />
    @if($errors->any())<div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>@endif

    <section class="rounded-lg border border-slate-200 bg-white" aria-labelledby="rekap-title">
        <header class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4 sm:px-6">
            <h2 id="rekap-title" class="text-lg font-bold">Jadwal dan Rekap</h2>
            <div class="flex flex-wrap items-center gap-2" aria-label="Laporan jadwal">
                @if($externalScores->isNotEmpty())
                    <a class="px-1 py-2 text-sm font-semibold text-cyan-800 underline" href="#tambah-jadwal" onclick="document.getElementById('tambah-jadwal').open = true">Tambah Jadwal</a>
                @endif
                <a class="rounded-md border border-cyan-700 px-3 py-2 text-sm font-semibold text-cyan-800" href="{{ route('management.pkpa-compre.sessions.report.preview', $viewQuery) }}">Pratinjau Laporan</a>
                <a class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700" href="{{ route('management.pkpa-compre.sessions.report.preview', $viewQuery + ['print' => 1]) }}" target="_blank" rel="noopener noreferrer">Cetak A4</a>
                <a class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700" href="{{ route('management.pkpa-compre.sessions.report.pdf', $viewQuery) }}">Unduh PDF</a>
                <a class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700" href="{{ route('management.pkpa-compre.sessions.report.excel', $viewQuery) }}">Unduh Excel</a>
            </div>
        </header>

        <nav class="mt-3 flex flex-wrap gap-x-4 border-b border-slate-200 px-4 sm:px-6" aria-label="Filter status sidang">
            @foreach(['all' => 'Semua Jadwal', 'draft' => 'Draf', 'verified' => 'Jadwal Tampil'] as $value => $label)
                <a href="{{ route('management.pkpa-compre.sessions.index', $tabsQuery + ($value === 'all' ? [] : ['status' => $value])) }}"
                    @if($value === $currentStatus) aria-current="page" @endif
                    class="inline-flex min-h-11 items-center gap-2 border-b-2 px-1 text-sm font-semibold {{ $value === $currentStatus ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">
                    {{ $label }} <span class="text-xs tabular-nums">{{ $counts[$value] }}</span>
                </a>
            @endforeach
        </nav>
        <form method="GET" class="grid items-end gap-3 border-b border-slate-200 bg-slate-50 px-4 py-4 sm:grid-cols-2 sm:px-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,0.7fr)_minmax(0,1.35fr)_minmax(0,0.75fr)_auto]">
            @if($currentStatus !== 'all')<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
            <label class="min-w-0 text-sm font-semibold">Program
                <select name="program_id" class="si-input min-h-11">
                    <option value="">Semua program</option>
                    @foreach($programs as $program)<option value="{{ $program->id }}" @selected($programId === $program->id)>{{ $program->code }}</option>@endforeach
                </select>
            </label>
            <label class="min-w-0 text-sm font-semibold">Tahap
                <select name="stage" class="si-input min-h-11">
                    <option value="">Semua tahap</option>
                    @foreach(['I', 'II'] as $stage)
                        <option value="{{ $stage }}" @selected(($filters['stage'] ?? '') === $stage)>Sidang {{ $stage }}</option>
                    @endforeach
                </select>
            </label>
            <label class="min-w-0 text-sm font-semibold">Cari mahasiswa
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="150" placeholder="Nama atau NIM" class="mt-1 block min-h-11 w-full rounded-md border-slate-300 px-3 text-sm">
            </label>
            <label class="min-w-0 text-sm font-semibold">Tanggal sidang
                <input type="date" name="date" value="{{ $filters['date'] ?? '' }}" class="mt-1 block min-h-11 w-full rounded-md border-slate-300 px-3 text-sm">
            </label>
            <div class="flex flex-wrap gap-2">
                <button class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-semibold text-white">Terapkan</button>
                @if(filled($filters['q'] ?? null) || filled($filters['date'] ?? null))
                    <a class="inline-flex min-h-11 items-center rounded-md border border-slate-300 bg-white px-3 text-sm font-semibold" href="{{ route('management.pkpa-compre.sessions.index', $programQuery + ($currentStatus === 'all' ? [] : ['status' => $currentStatus])) }}">Reset</a>
                @endif
            </div>
        </form>

        @if($sessions->contains(fn ($item) => $item->stage === 'I' && $progress->has($item->id)) && $currentStatus !== 'verified')
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-6">
                <div>
                    <p class="text-sm font-bold">{{ $readyIds->count() }} siap diajukan di halaman ini</p>
                    <p class="text-xs text-slate-600">Khusus Tahap I PKPA-2026-G1: 3 laporan portofolio wajib. IA dicatat terpisah.</p>
                </div>
                @if($readyIds->isNotEmpty())
                    <form method="POST" action="{{ route('management.pkpa-compre.sessions.submit-ready') }}">
                        @csrf
                        @foreach($readyIds as $id)<input type="hidden" name="sessions[]" value="{{ $id }}">@endforeach
                        <button type="submit" class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Ajukan {{ $readyIds->count() }} Sidang</button>
                    </form>
                @endif
            </div>
        @endif

        @forelse($sessions->getCollection()->groupBy(fn ($row) => $row->starts_at->toDateString()) as $date => $daySessions)
            <section class="px-4 py-4 sm:px-6" aria-labelledby="tanggal-{{ $date }}">
                <h3 id="tanggal-{{ $date }}" class="border-b border-slate-200 pb-2 text-sm font-bold">{{ $daySessions->first()->starts_at->locale('id')->translatedFormat('l, j F Y') }}</h3>
                <ul class="divide-y divide-slate-200">
                    @foreach($daySessions as $session)
                        @php
                            $isVerified = isset($session->eligibility_snapshot['verified_at']);
                            $confirmed = count(\App\Support\PkpaComprePolicy::confirmedChecks($session));
                            $reports = $progress->get($session->id);
                            $rowStatus = match (true) {
                                $isVerified => 'Jadwal Tampil',
                                $reports === null => 'Draf / '.$confirmed.' dari '.$totalChecks,
                                $reports['ready'] => 'Siap Diajukan',
                                ! empty($reports['missing']) => 'Laporan Belum Lengkap',
                                $session->stage === 'II' && ! $reports['blocker'] => 'Konfirmasi Rubrik',
                                default => 'Tertahan',
                            };
                            $final = $session->internalScores->where('status', 'submitted')->count() + (int) ($session->externalScore->status === 'submitted');
                            $summary = \App\Support\PkpaComprePolicy::summary($session);
                        @endphp
                        <li class="grid min-w-0 grid-cols-1 items-center gap-x-3 gap-y-2 py-3 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)_minmax(0,0.85fr)_minmax(0,0.65fr)_auto]">
                            <div class="min-w-0">
                                <p class="break-words text-sm font-bold">{{ $session->externalScore->student_name_snapshot }}</p>
                                <p class="break-all text-xs text-slate-600">Tahap {{ $session->stage }} · {{ $session->externalScore->student_number_snapshot }}</p>
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold tabular-nums">{{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }} WIB</p>
                                <p class="break-words text-xs text-slate-600">{{ $session->roomLabel() }}</p>
                            </div>
                            <div class="min-w-0">
                                <p class="inline-block rounded-md px-2 py-1 text-xs font-semibold {{ $isVerified || ($reports['ready'] ?? false) ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }}">
                                    {{ $rowStatus }}
                                </p>
                                @if($reports !== null)
                                    <p class="mt-1 text-xs text-slate-600">{{ count($reports['uploaded']) }}/{{ count(\App\Support\PkpaComprePolicy::domains($session->stage)) }} laporan
                                        @if($reports['missing']) · Kurang: {{ implode(', ', $reports['missing']) }}@endif
                                    </p>
                                @endif
                            </div>
                            <div class="min-w-0 text-xs text-slate-600">
                                <p>{{ $isVerified ? $final.' dari 4 nilai final' : 'Penilaian belum dibuka' }}</p>
                                @if($summary)<p class="font-bold text-slate-900">{{ number_format($summary['numeric'], 2, ',', '.') }} / {{ $summary['letter'] }}</p>@endif
                            </div>
                            <a class="inline-flex min-h-10 justify-self-start items-center rounded-md border border-cyan-700 px-3 text-sm font-semibold text-cyan-800 lg:justify-self-end"
                                href="{{ route('management.pkpa-compre.sessions.show', ['session' => $session, 'page' => $sessions->currentPage()] + $viewQuery) }}">{{ $isVerified ? 'Lihat Detail' : ($reports !== null ? 'Periksa Laporan' : 'Periksa Syarat') }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="px-4 py-8 text-sm text-slate-600 sm:px-6">{{ $viewQuery !== $programQuery ? 'Tidak ada jadwal yang cocok dengan filter.' : 'Belum ada jadwal komprehensif.' }}</p>
        @endforelse
        @if($sessions->hasPages())<div class="border-t border-slate-200 p-4 sm:px-6">{{ $sessions->links() }}</div>@endif
    </section>

    <details id="tambah-jadwal" class="scroll-mt-4 rounded-lg border border-slate-200 bg-white p-4 sm:p-6" @if($errors->any() && old('external_score_id')) open @endif>
        <summary class="cursor-pointer font-bold">Tambah Jadwal Draf</summary>
        @if($externalScores->isEmpty())
            <p class="mt-3 text-sm text-slate-600">Tidak ada penugasan eksternal yang belum dijadwalkan.</p>
            <a href="{{ route('management.pkpa-compre.index', $programQuery) }}#tambah-penguji" class="mt-2 inline-flex text-sm font-semibold text-cyan-800 hover:underline">Tambah Penugasan Penguji</a>
        @else
            <form method="POST" action="{{ route('management.pkpa-compre.sessions.store') }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="min-w-0 text-sm font-semibold">Mahasiswa dan penguji eksternal
                        <select name="external_score_id" required class="si-input">
                            <option value="">Pilih penugasan eksternal</option>
                            @foreach($externalScores as $score)<option value="{{ $score->id }}" @selected(old('external_score_id') == $score->id)>Tahap {{ $score->examinerLink->stage }} / {{ $score->student_name_snapshot }} ({{ $score->student_number_snapshot }}) / {{ $score->examinerLink->examiner_name }} / {{ $score->examinerLink->exam_date->format('d/m/Y') }}</option>@endforeach
                        </select>
                    </label>
                    @foreach(['internal_one' => 'Penguji internal 1', 'internal_two' => 'Penguji internal 2', 'chair' => 'Ketua Sidang / Pembimbing'] as $field => $label)
                        <label class="min-w-0 text-sm font-semibold">{{ $label }}
                            <select name="{{ $field }}" required class="si-input">
                                <option value="">Pilih dosen</option>
                                @foreach($assessors as $assessor)<option value="{{ $assessor->id }}" @selected(old($field) == $assessor->id)>{{ user_display_name($assessor, 'pembimbing_dalam') }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                    <label class="text-sm font-semibold">Mulai sidang (WIB)<input class="si-input" required type="datetime-local" name="starts_at" value="{{ old('starts_at') }}"></label>
                    <label class="text-sm font-semibold">Kode ruang Gedung B<input class="si-input" name="room_number" maxlength="20" pattern="[A-Za-z0-9_-]+" value="{{ old('room_number') }}"></label>
                </div>
                <p class="text-sm text-slate-600">Ruang Sidang Gedung B / 90 menit / I: {{ \App\Support\PkpaComprePolicy::ALL_DOMAINS_LABEL }} / II: {{ \App\Support\PkpaComprePolicy::domainLabel('II') }}</p>
                <button class="rounded-md bg-cyan-700 px-4 py-2 font-bold text-white">Simpan Jadwal Draf</button>
            </form>
        @endif
    </details>
</div>
@endsection
