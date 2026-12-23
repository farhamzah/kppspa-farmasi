@extends('layouts.app')
@section('title', 'Periksa PDF Portofolio')
@section('page_title', 'Pemeriksaan Portofolio')
@section('content')
@php
    $pdf = $portfolio->latestSignedDocument;
    $preview = route('pkpa-signed-documents.show', $pdf);
    $queue = route('internal-supervisor.pkpa-portfolios.index', request()->only('q', 'status', 'venue', 'page'));
@endphp
<div class="min-w-0 space-y-4">
    <a class="inline-flex py-2 text-sm font-semibold text-cyan-800 hover:underline" href="{{ $queue }}">&larr; Kembali ke antrean</a>
    @if($errors->any())<p role="alert" class="rounded-lg bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 p-5">
            <div>
                <h2 class="text-lg font-bold text-slate-950">{{ $run->studentDisplayName() }} &middot; {{ $run->assessmentVenue() }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $run->enrollment?->student_number }} &middot; {{ $run->practiceSite?->name }}</p>
            </div>
            <div class="flex flex-wrap gap-2 text-sm font-semibold text-cyan-800">
                <a class="rounded-md border border-cyan-200 px-3 py-3" href="{{ $preview }}" target="_blank" rel="noopener">Buka PDF di tab baru</a>
                <a class="rounded-md border border-slate-300 px-3 py-3" href="{{ route('pkpa-signed-documents.show', ['document' => $pdf, 'download' => 1]) }}">Unduh PDF</a>
            </div>
        </header>
        <div class="grid lg:grid-cols-[minmax(0,1fr)_20rem]">
            <iframe class="h-[55vh] w-full bg-slate-100 lg:h-[72vh]" src="{{ $preview }}" title="PDF portofolio {{ $run->studentDisplayName() }} versi {{ $pdf->version_number }}"></iframe>
            <aside class="min-w-0 space-y-4 p-5 text-sm">
                <div>
                    <h3 class="text-base font-bold {{ $state === 'approved' ? 'text-emerald-700' : 'text-slate-900' }}">{{ $portfolio::UPLOAD_LABELS[$state] }}</h3>
                    <p class="mt-1 text-slate-600">PDF versi {{ $pdf->version_number }} &middot; {{ $pdf->created_at->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') }} WIB</p>
                </div>
                @if($state === 'ready')
                    <form method="POST" action="{{ route('internal-supervisor.pkpa-portfolios.approve', $portfolio) }}" class="grid gap-3">
                        @csrf
                        <input type="hidden" name="document_id" value="{{ $pdf->id }}">
                        <label class="grid gap-2 font-semibold">Catatan untuk mahasiswa
                            <textarea name="comments" maxlength="1000" rows="5" class="w-full rounded-md border border-slate-300 p-3 font-normal" placeholder="Wajib untuk permintaan revisi">{{ old('document_id') == $pdf->id ? old('comments') : '' }}</textarea>
                        </label>
                        <button class="min-h-11 rounded-md bg-emerald-700 px-4 font-bold text-white hover:bg-emerald-800" onclick="return confirm('Setujui dan kunci PDF versi {{ $pdf->version_number }}?')">Setujui PDF</button>
                        <button class="min-h-11 rounded-md border border-amber-400 px-4 font-bold text-amber-900" formaction="{{ route('internal-supervisor.pkpa-portfolios.revision', $portfolio) }}">Minta Revisi</button>
                    </form>
                @endif
                @include('shared.pkpa-pdf-reviews')
            </aside>
        </div>
    </section>
</div>
@endsection
