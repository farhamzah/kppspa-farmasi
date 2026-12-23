@extends('layouts.app')
@section('title', 'Nilai per Wahana')
@section('page_title', 'Nilai per Wahana')
@section('content')
<section class="rounded-lg border border-slate-200 bg-white">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 p-4 sm:px-6">
        <div>
            <h2 class="text-lg font-bold">Nilai Wahana PKPA</h2>
            <p class="text-sm text-slate-600">Nilai per wahana belum merupakan nilai akhir keseluruhan Program PKPA.</p>
        </div>
        <span class="text-sm font-semibold text-slate-600">{{ $releases->count() }} dari {{ $runs->count() }} rotasi sudah dirilis</span>
    </header>
    <div class="divide-y divide-slate-200">
        @forelse($runs as $run)
            @php($release = $releases->get($run->id))
            <article class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-6">
                <div class="min-w-0 break-words">
                    <h3 class="font-bold text-slate-950">{{ $run->assessmentVenue() }}</h3>
                    <p class="text-sm text-slate-700">{{ $run->practiceSite?->name }}</p>
                    <p class="mt-1 text-xs text-slate-600">{{ $run->scheduled_start_date?->format('d/m/Y') }} - {{ $run->scheduled_end_date?->format('d/m/Y') }}</p>
                </div>
                @if($release)
                    <div class="sm:text-right">
                        <p class="text-lg font-bold tabular-nums text-emerald-800">{{ $release->student_visible_snapshot['final_score'] ?? $release->gradeResult->final_score }} / {{ (float) ($release->student_visible_snapshot['maximum_score'] ?? $release->gradeResult->maximum_score) }}</p>
                        <p class="text-xs text-slate-600">Dirilis {{ $release->released_at?->locale('id')->translatedFormat('d M Y') }}</p>
                    </div>
                @else
                    <span class="rounded-md bg-slate-100 px-3 py-2 text-sm font-semibold text-slate-600">Belum dirilis</span>
                @endif
            </article>
        @empty
            <p class="p-4 text-sm text-slate-600">Belum ada rotasi PKPA.</p>
        @endforelse
    </div>
</section>
@endsection
