@extends('layouts.app')
@section('title', 'Unggahan Portofolio')
@section('page_title', 'Portofolio PKPA')
@section('content')
@php
    $run = $portfolio->rotationRun;
    $state = $portfolio->uploadReviewState();
@endphp
<div class="mx-auto max-w-4xl space-y-4">
    <a class="inline-flex py-2 text-sm font-semibold text-cyan-800 hover:underline" href="{{ route('student.pkpa-portfolios.index') }}">&larr; Semua wahana</a>
    @if($errors->any())<p role="alert" class="rounded-lg bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <header class="flex flex-wrap items-center justify-between gap-3 p-5">
            <div>
                <h2 class="text-lg font-bold text-slate-950">{{ $run->assessmentVenue() }} &middot; {{ $run->practiceSite?->name }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $run->scheduled_start_date?->translatedFormat('d M Y') }} - {{ $run->scheduled_end_date?->translatedFormat('d M Y') }}</p>
            </div>
            @if($state)<span class="text-sm font-bold {{ $state === 'approved' ? 'text-emerald-700' : ($state === 'revision' ? 'text-amber-800' : 'text-cyan-800') }}">{{ $portfolio::UPLOAD_LABELS[$state] }}</span>@endif
        </header>
        @if($portfolio->reviews->isNotEmpty())
            <div class="space-y-3 px-5 pb-5 text-sm">@include('shared.pkpa-pdf-reviews')</div>
        @endif
        @include('shared.pkpa-signed-portfolio', ['allowSignedUpload' => true, 'uploadOnly' => true])
        @if($portfolio->integrity_acknowledged_at || $portfolio->sectionRecords()->whereNotNull('manual_payload')->exists() || $portfolio->caseReports()->exists() || $portfolio->weeklyReflections()->exists() || $portfolio->selfAssessments()->exists() || $portfolio->documentationItems()->exists())
            <a href="{{ route('student.pkpa-portfolios.show', ['portfolio' => $portfolio, 'editor' => 1]) }}" class="inline-flex px-5 py-4 text-sm font-medium text-slate-600 underline">Buka isian lama SAFA</a>
        @endif
    </section>
</div>
@endsection
