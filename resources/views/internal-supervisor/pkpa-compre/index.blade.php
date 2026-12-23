@extends('layouts.app')
@section('title', 'Sidang Komprehensif')
@section('page_title', 'Sidang Komprehensif')
@section('content')
<section class="bg-white p-4 sm:p-6">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
        <h2 class="text-lg font-bold">Tugas Sidang Saya</h2>
        <span class="text-sm text-slate-600">{{ $scores->count() }} sidang · {{ $scores->where('status', 'submitted')->count() }} nilai terkunci</span>
    </header>
    <div class="divide-y divide-slate-200">
        @forelse($scores as $score)
            <article class="flex flex-wrap items-center justify-between gap-4 py-4">
                <div class="min-w-0 break-words">
                    <p class="text-sm font-semibold text-cyan-800">Tahap {{ $score->compreSession->stage }} · {{ $score->compreSession->starts_at->locale('id')->translatedFormat('l, d F Y · H:i') }} - {{ $score->compreSession->ends_at->format('H:i') }} WIB</p>
                    <h3 class="my-1 font-bold">{{ $score->student_name_snapshot }} <small class="font-normal text-slate-600">{{ $score->student_number_snapshot }}</small></h3>
                    <p class="text-sm font-semibold {{ $score->panel_slot === 'chair' ? 'text-amber-800' : 'text-slate-800' }}">{{ $score->panel_slot !== 'chair' && $score->compreSession->external_domain !== 'ALL' ? 'Penguji Internal / ' : '' }}{{ \App\Support\PkpaComprePolicy::coverage($score->compreSession, $score->panel_slot) }}</p>
                    <p class="text-sm text-slate-600">{{ $score->compreSession->roomLabel() }} / {{ ['draft'=>'Draf', 'correction'=>'Dalam koreksi', 'submitted'=>'Final terkunci'][$score->status] }}</p>
                </div>
                <a class="rounded-lg bg-cyan-700 px-4 py-2 text-sm font-bold text-white" href="{{ route('pkpa-compre.internal.show', $score) }}">{{ $score->status === 'submitted' ? 'Lihat Nilai' : 'Isi Nilai' }}</a>
            </article>
        @empty
            <p class="py-4 text-sm text-slate-600">Belum ada jadwal sidang terverifikasi untuk peran ini.</p>
        @endforelse
    </div>
</section>
@endsection
