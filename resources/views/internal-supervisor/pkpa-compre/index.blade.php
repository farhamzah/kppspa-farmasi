@extends('layouts.app')
@section('title', 'Sidang Komprehensif')
@section('page_title', 'Sidang Komprehensif')
@section('content')
<section class="bg-white p-4 sm:p-6">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
        <h2 class="text-lg font-bold">Jadwal, Undangan &amp; Portofolio</h2>
        <span class="text-sm text-slate-600">{{ $scores->count() }} sidang · {{ $scores->where('status', 'submitted')->count() }} nilai terkunci</span>
    </header>
    <div class="divide-y divide-slate-200">
        @forelse($scores as $score)
            <article class="flex flex-wrap items-center justify-between gap-4 py-4">
                <div class="min-w-0 break-words">
                    <p class="text-sm font-semibold text-cyan-800">Tahap {{ $score->compreSession->stage }} · {{ $score->compreSession->starts_at->locale('id')->translatedFormat('l, d F Y · H:i') }} - {{ $score->compreSession->ends_at->format('H:i') }} WIB</p>
                    <h3 class="my-1 font-bold">{{ $score->student_name_snapshot }} <small class="font-normal text-slate-600">{{ $score->student_number_snapshot }}</small></h3>
                    <p class="text-sm font-semibold {{ $score->panel_slot === 'chair' ? 'text-amber-800' : 'text-slate-800' }}">{{ $score->panel_slot !== 'chair' && $score->compreSession->external_domain !== 'ALL' ? 'Penguji Internal / ' : '' }}{{ \App\Support\PkpaComprePolicy::coverage($score->compreSession, $score->panel_slot) }}</p>
                    <p class="text-sm text-slate-600">{{ $score->compreSession->roomLabel() }} / Nilai: {{ ['draft'=>'Belum final', 'correction'=>'Dalam koreksi', 'submitted'=>'Final terkunci'][$score->status] }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($invitations[$score->id] ?? null)
                        <a class="inline-flex min-h-11 items-center rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold" href="{{ route('pkpa-compre.internal.invitation', $score) }}" target="_blank" rel="noopener">Undangan Disahkan</a>
                    @else
                        <span class="text-sm text-amber-800">Undangan belum disahkan koordinator</span>
                    @endif
                    <a class="inline-flex min-h-11 items-center rounded-md bg-cyan-700 px-4 py-2 text-sm font-bold text-white" href="{{ route('pkpa-compre.internal.show', $score) }}">Portofolio dan Nilai</a>
                </div>
                <div class="w-full border-t border-slate-100 pt-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold">PDF portofolio:</span>
                        @forelse(($portfolios[$score->id] ?? collect()) as $code => $pdf)
                            <a class="inline-flex min-h-10 items-center rounded-md border border-cyan-200 bg-cyan-50 px-3 text-sm font-semibold text-cyan-900" href="{{ route('pkpa-compre.internal.portfolio', ['score' => $score, 'document' => $pdf]) }}" target="_blank" rel="noopener noreferrer">{{ (\App\Support\PkpaComprePolicy::DOMAINS + \App\Support\PkpaComprePolicy::SECOND_DOMAINS)[$code] }} <span class="ml-2 text-xs">v{{ $pdf->version_number }}</span></a>
                        @empty
                            <span class="text-sm text-amber-800">Belum ada PDF portofolio yang tersedia untuk penugasan ini.</span>
                        @endforelse
                    </div>
                </div>
            </article>
        @empty
            <p class="py-4 text-sm text-slate-600">Belum ada jadwal sidang terverifikasi untuk peran ini.</p>
        @endforelse
    </div>
</section>
@endsection
