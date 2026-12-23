@extends('layouts.app')
@section('title', 'Portofolio PKPA')
@section('page_title', 'Portofolio PKPA')
@section('content')
<section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
    <header class="flex flex-wrap items-center justify-between gap-2 p-5">
        <h2 class="text-lg font-bold text-slate-950">Laporan portofolio per wahana</h2>
        <a class="py-2 text-sm font-semibold text-cyan-800 hover:underline" href="{{ route('student.pkpa-exams.index') }}">Syarat dan jadwal sidang &rarr;</a>
    </header>
    @forelse($portfolios as $portfolio)
        @php
            $run = $portfolio->rotationRun;
            $state = $portfolio->uploadReviewState();
            $pdf = $portfolio->latestSignedDocument;
        @endphp
        <article class="grid items-center gap-4 border-t border-slate-200 p-5 sm:grid-cols-[minmax(0,1fr)_auto] xl:grid-cols-[minmax(0,1fr)_14rem_auto]">
            <div>
                <h3 class="font-bold text-slate-950">{{ $run->assessmentVenue() }}</h3>
                <p class="text-sm text-slate-700">{{ $run->practiceSite?->name }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $run->scheduled_start_date?->translatedFormat('d M Y') }} - {{ $run->scheduled_end_date?->translatedFormat('d M Y') }}</p>
            </div>
            <div class="text-sm">
                <p class="font-semibold {{ $state === 'approved' ? 'text-emerald-700' : ($state === 'ready' ? 'text-cyan-800' : 'text-amber-800') }}">{{ $portfolio::UPLOAD_LABELS[$state] ?? ($pdf ? 'PDF tidak tersedia' : 'Belum diunggah') }}</p>
                @if($pdf)<p class="mt-1 text-xs text-slate-600">Versi {{ $pdf->version_number }} &middot; {{ $pdf->created_at->translatedFormat('d M Y') }}</p>@endif
            </div>
            <a href="{{ route('student.pkpa-portfolios.show', $portfolio) }}" class="rounded-md bg-cyan-700 px-4 py-3 text-center text-sm font-semibold text-white hover:bg-cyan-800 sm:col-span-2 xl:col-span-1">
                {{ $state === 'revision' ? 'Lihat revisi' : ($state || !$portfolio->acceptsUpload() ? 'Lihat dokumen' : 'Unggah PDF') }}
            </a>
        </article>
    @empty
        <p class="border-t border-slate-200 p-5 text-sm text-slate-600">Belum ada wahana untuk unggahan portofolio.</p>
    @endforelse
</section>
@endsection
