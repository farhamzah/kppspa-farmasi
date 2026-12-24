@extends('layouts.app')
@section('title', 'Presensi & Logbook')
@section('page_title', 'Presensi & Logbook')
@section('content')
@php
    $filters = request()->only('q', 'domain', 'date_from', 'date_to');
    $historyUrl = fn ($status) => request()->url().'?'.http_build_query(['tab' => 'history', 'status' => $status] + $filters);
    $field = 'mt-1 block h-11 w-full min-w-0 rounded-lg border border-slate-300 bg-white px-3 font-normal text-slate-900';
    $tabs = ['overview' => 'Ringkasan', 'validation' => 'Perlu Validasi', 'history' => 'Riwayat'];
    $selectable = fn ($day) => $day->attendanceReady() || $day->logbookReady();
@endphp
<div class="space-y-4">
    @if($errors->any())<div role="alert" class="bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>@endif
    @if($selectedRun)
        <a class="font-semibold text-cyan-800" href="{{ route('internal-supervisor.pkpa-operations.index') }}">Semua mahasiswa bimbingan</a>
        <h2 class="text-lg font-bold">{{ $selectedRun->studentDisplayName() }} &middot; {{ $selectedRun->practiceSite?->name }}</h2>
    @endif
    <div class="border-y border-slate-200 bg-white px-4 pt-4">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-sm font-semibold text-slate-700">{{ $runs->count() }} penempatan &middot; {{ $history->count() }} catatan harian</p>
            <div class="flex flex-wrap gap-3 text-sm font-bold">
                <a class="text-emerald-800 hover:underline" href="{{ $historyUrl('completed') }}">{{ $history->count() - $unfinished->count() }} selesai</a>
                @if($unfinished->isNotEmpty())
                    <a class="rounded-md bg-amber-50 px-2 text-amber-900 underline underline-offset-2" href="{{ $historyUrl('unfinished') }}">{{ $unfinished->count() }} belum selesai</a>
                @endif
            </div>
        </div>
        <nav aria-label="Pemantauan harian" class="mt-3 flex flex-wrap gap-x-5 text-sm font-bold">
            @foreach($tabs as $key => $label)
                <a href="{{ request()->url().'?'.http_build_query(['tab' => $key] + $filters) }}"
                    @if($tab === $key) aria-current="page" @endif
                    class="border-b-2 py-3 {{ $tab === $key ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">
                    {{ $label }}
                    @if($key !== 'overview')<span class="ml-1 rounded bg-slate-100 px-2 py-1 text-xs">{{ $key === 'validation' ? $pending->count() : $history->count() }}</span>@endif
                </a>
            @endforeach
        </nav>
        <details @if($tab !== 'overview' || array_filter($filters)) open @endif>
        <summary class="cursor-pointer border-t border-slate-100 py-3 text-sm font-semibold text-cyan-800">Pencarian &amp; filter</summary>
        <form class="grid gap-3 border-t border-slate-100 py-4 text-sm font-semibold sm:grid-cols-2 xl:flex xl:flex-wrap xl:items-end">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="min-w-0 flex-1">Mahasiswa, tempat atau kegiatan
                <input name="q" type="search" value="{{ request('q') }}" placeholder="Nama, NIM, tempat, kegiatan" class="{{ $field }}">
            </label>
            @unless($selectedRun)
                <label class="min-w-0">Wahana
                    <select name="domain" class="{{ $field }}"><option value="">Semua wahana</option>
                        @foreach($domains as $domain)<option value="{{ $domain->id }}" @selected(request('domain') == $domain->id)>{{ $domain->name }}</option>@endforeach
                    </select>
                </label>
            @endunless
            @foreach(['date_from' => 'Dari tanggal', 'date_to' => 'Sampai tanggal'] as $key => $label)
                <label class="min-w-0">{{ $label }}<input type="date" name="{{ $key }}" value="{{ request($key) }}" class="{{ $field }}"></label>
            @endforeach
            @if($tab === 'history')
                <label>Status
                    <select name="status" class="{{ $field }}">
                        @if($status === 'attendance_approved')<option selected value="attendance_approved">Presensi disetujui</option>@endif
                        @if($status === 'attendance_revision')<option selected value="attendance_revision">Presensi perlu revisi / ditolak</option>@endif
                        @foreach(['' => 'Semua status', 'completed' => 'Selesai', 'unfinished' => 'Belum selesai', 'revision' => 'Revisi / ditolak', 'missing' => 'Belum lengkap'] as $key => $label)
                            <option value="{{ $key }}" @selected($key === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div class="flex items-end gap-3">
                <button class="h-11 rounded-lg bg-cyan-700 px-4 text-white">Terapkan</button>
                <a class="py-3 text-cyan-800" href="{{ request()->url() }}?tab={{ $tab }}">Reset</a>
            </div>
        </form>
        </details>
    </div>
    @if($tab === 'overview')
        @if($unfinished->isNotEmpty())
            <section class="border-l-4 border-amber-400 bg-white px-4 py-3 text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="font-bold text-amber-900">Belum selesai ({{ $unfinished->count() }})</h2>
                    <a class="font-semibold text-cyan-800 underline" href="{{ $historyUrl('unfinished') }}">Lihat semua</a>
                </div>
                @foreach($unfinished->take(4) as $issue)
                    <a class="mt-2 grid gap-1 border-t border-slate-100 pt-2 hover:text-cyan-800 md:grid-cols-[8rem_minmax(0,1fr)_minmax(0,1fr)]"
                        href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $issue->run, 'tab' => 'history', 'date_from' => $issue->date, 'date_to' => $issue->date]) }}">
                        <span>{{ ($issue->attendance?->attendance_date ?? $issue->logbook->entry_date)->translatedFormat('d M Y') }}</span>
                        <span class="font-semibold">{{ $issue->run->studentDisplayName() }} &middot; {{ $issue->run->assessmentVenue() }}</span>
                        <span>{{ $issue->outstandingLabel() }}</span>
                    </a>
                @endforeach
            </section>
        @endif
        <div class="divide-y divide-slate-200 bg-white">
            @forelse($runs->sortBy([fn ($a, $b) => strcasecmp($a->studentDisplayName(), $b->studentDisplayName()), ['scheduled_start_date', 'asc']]) as $run)
                @php($items = $groups[$run->id])
                <div class="grid items-center gap-2 px-4 py-3 text-sm xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
                    <div class="min-w-0 flex-1">
                        <h3 class="font-bold">{{ $run->studentDisplayName() }} &middot; {{ $run->assessmentVenue() }}</h3>
                        <p class="text-slate-600">{{ $run->practiceSite?->name }}</p>
                    </div>
                    <p class="text-slate-700">{{ $items->whereNotNull('attendance')->count() }} presensi &middot; {{ $items->whereNotNull('logbook')->count() }} logbook &middot; {{ $items->filter->complete()->count() }} hari selesai</p>
                    <div class="flex flex-wrap gap-4 font-semibold text-cyan-800">
                        @if($items->contains(fn ($item) => $item->pending()))
                        <a href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'tab' => 'validation'] + $filters) }}">{{ $items->filter->pending()->count() }} perlu validasi</a>
                        @endif
                        <a href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'tab' => 'history'] + $filters) }}">Riwayat</a>
                    </div>
                </div>
            @empty
                <p class="p-5">Tidak ada penempatan sesuai filter.</p>
            @endforelse
        </div>
    @else
        @if($tab === 'validation' && $days->getCollection()->contains($selectable))
            <x-pkpa.bulk-validation :action="route('internal-supervisor.pkpa-operations.approve-days')" />
        @endif
        @forelse($days->getCollection()->groupBy('run.id') as $runId => $items)
            @php($run = $items->first()->run)
            <section class="divide-y divide-slate-200 border-y border-slate-200 bg-white">
                <header class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 p-4">
                    <div>
                        <h3 class="font-bold">{{ $run->studentDisplayName() }} <span class="text-sm font-normal">{{ $run->enrollment?->student_number }}</span></h3>
                        <p class="text-sm text-slate-600">{{ $run->assessmentVenue() }} &middot; {{ $run->practiceSite?->name }}</p>
                    </div>
                    @if($tab === 'validation' && $items->contains($selectable))
                        <label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm font-semibold">
                            <input type="checkbox" class="h-5 w-5 accent-cyan-700" data-bulk-group-select="{{ $runId }}">
                            Pilih mahasiswa ini ({{ $items->filter($selectable)->count() }} hari di halaman ini)
                        </label>
                    @endif
                </header>
                @foreach($items as $day)
                    @include('internal-supervisor.pkpa-operations.day')
                @endforeach
            </section>
        @empty
            <p class="bg-white p-6 text-center text-slate-600">{{ $tab === 'validation' ? 'Tidak ada presensi atau logbook yang perlu diperiksa.' : 'Tidak ada catatan harian sesuai filter.' }}</p>
        @endforelse
        {{ $days->links() }}
    @endif
</div>
@endsection
