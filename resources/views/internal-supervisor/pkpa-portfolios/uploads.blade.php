@extends('layouts.app')
@section('title', 'Pemeriksaan Portofolio')
@section('page_title', 'Pemeriksaan Portofolio')
@section('content')
@php
    $tabs = ['ready' => 'Perlu diperiksa', 'revision' => 'Menunggu revisi', 'approved' => 'Disetujui', 'all' => 'Semua PDF'];
    $rows = $pagination->getCollection();
@endphp
<div class="min-w-0 space-y-4">
    <section class="rounded-lg border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4">
            <h2 class="text-lg font-bold text-slate-950">Unggahan PDF per wahana</h2>
            <a href="{{ route('internal-supervisor.pkpa-assessments.index') }}" class="py-2 text-sm font-semibold text-cyan-800 hover:underline">Nilai per Wahana &rarr;</a>
        </div>
        <nav aria-label="Status pemeriksaan" class="mt-2 flex flex-wrap gap-x-5 border-b border-slate-200 px-5">
            @foreach($tabs as $key => $label)
                <a href="{{ route('internal-supervisor.pkpa-portfolios.index', ['status' => $key] + $filters) }}"
                   @if($status === $key) aria-current="page" @endif
                   class="inline-flex min-h-12 items-center gap-2 border-b-2 text-sm font-semibold {{ $status === $key ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">
                    {{ $label }} <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs tabular-nums">{{ $counts[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </nav>
        <form class="grid items-end gap-3 p-5 md:grid-cols-[minmax(0,1fr)_minmax(10rem,0.6fr)_auto]">
            <input type="hidden" name="status" value="{{ $status }}">
            <label class="grid gap-1 text-sm font-semibold">Cari mahasiswa atau tempat
                <input type="search" name="q" maxlength="120" value="{{ $filters['q'] ?? '' }}" placeholder="Nama, NIM, atau tempat praktik" class="si-input h-11 w-full min-w-0 font-normal">
            </label>
            <label class="grid gap-1 text-sm font-semibold">Wahana
                <select name="venue" class="si-input h-11 w-full font-normal">
                    <option value="">Semua wahana</option>
                    @foreach($venues as $venue)
                        <option @selected(($filters['venue'] ?? '') === $venue)>{{ $venue }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-center gap-4">
                <button class="min-h-11 rounded-md bg-cyan-700 px-5 text-sm font-semibold text-white hover:bg-cyan-800">Terapkan</button>
                <a href="{{ route('internal-supervisor.pkpa-portfolios.index', ['status' => $status]) }}" class="py-2 text-sm font-semibold text-slate-600">Reset</a>
            </div>
        </form>
    </section>
    @if($errors->any())<p role="alert" class="rounded-lg bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
    @if($rows->contains(fn ($run) => $states[$run->id] === 'ready'))
        <x-pkpa.bulk-validation :action="route('internal-supervisor.pkpa-portfolios.bulk-approve')" label="Setujui PDF Terpilih" />
    @endif
    @forelse($rows->groupBy(fn ($run) => $run->assessmentVenue()) as $venue => $group)
        <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <header class="flex items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-5 py-3">
                <h2 class="font-bold text-slate-950">{{ $venue }}</h2>
                <span class="text-xs font-semibold text-slate-600">{{ $group->count() }} PDF</span>
            </header>
            <div class="divide-y divide-slate-100">
                @foreach($group->sortBy(fn ($run) => $run->studentDisplayName()) as $run)
                    @php
                        $portfolio = $run->currentPortfolio;
                        $pdf = $portfolio->latestSignedDocument;
                        $state = $states[$run->id];
                    @endphp
                    <article class="grid items-center gap-3 px-5 py-4 lg:grid-cols-[minmax(0,1fr)_auto_auto] lg:gap-6">
                        <div class="flex items-center gap-3">
                            @if($state === 'ready')
                                <input type="checkbox" name="ids[]" value="{{ $portfolio->id }}" form="bulk-validation" aria-label="Pilih PDF {{ $run->studentDisplayName() }}" class="h-5 w-5 shrink-0 accent-cyan-700">
                                <input type="hidden" name="documents[{{ $portfolio->id }}]" value="{{ $pdf->id }}" form="bulk-validation">
                            @endif
                            <div class="min-w-0">
                                <h3 class="font-bold text-slate-950">{{ $run->studentDisplayName() }}</h3>
                                <p class="mt-1 text-sm text-slate-600">{{ $run->enrollment?->student_number }} &middot; {{ $run->practiceSite?->name }}</p>
                            </div>
                        </div>
                        <div class="text-sm">
                            <p class="font-semibold {{ $state === 'approved' ? 'text-emerald-700' : ($state === 'revision' ? 'text-amber-800' : 'text-cyan-800') }}">{{ $tabs[$state] }}</p>
                            <p class="mt-1 text-xs text-slate-600">Versi {{ $pdf->version_number }} &middot; {{ $pdf->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <a class="px-2 py-3 text-sm font-semibold text-cyan-800 hover:underline" href="{{ route('pkpa-signed-documents.show', ['document' => $pdf, 'download' => 1]) }}">Unduh</a>
                            <a class="rounded-md bg-cyan-700 px-4 py-3 text-center text-sm font-bold text-white hover:bg-cyan-800"
                               href="{{ route('internal-supervisor.pkpa-portfolios.show', ['portfolio' => $portfolio] + $filters + ['page' => $pagination->currentPage()]) }}">{{ $state === 'ready' ? 'Periksa PDF' : 'Lihat PDF' }}</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <div class="rounded-lg bg-white px-5 py-8 text-center text-sm text-slate-600">
            {{ $status === 'ready' ? 'Tidak ada PDF yang menunggu pemeriksaan.' : 'Tidak ada PDF sesuai filter.' }}
            <a class="ml-1 font-bold text-cyan-800 underline" href="{{ route('internal-supervisor.pkpa-portfolios.index', ['status' => 'all']) }}">Semua unggahan</a>
        </div>
    @endforelse
    {{ $pagination->links() }}
</div>
@endsection
