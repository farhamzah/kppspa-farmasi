@extends('external.pkpa-compre.layout')
@section('title', 'Mahasiswa Ujian')
@section('content')
<header class="mb-6 border-b border-slate-200 pb-5">
    <p class="text-sm font-semibold text-cyan-700">{{ $link->exam_label }} / {{ $link->exam_date->format('d/m/Y') }}</p>
    <h1 class="mt-2 text-2xl font-bold break-words">{{ $link->examiner_name }}</h1>
    <p class="mt-1 text-sm text-slate-600">{{ $link->institution }}</p>
</header>
<div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-bold">Mahasiswa Ujian</h2><span class="text-sm text-slate-600">{{ $link->scores->where('status', 'submitted')->count() }} dari {{ $link->scores->count() }} nilai final</span></div>
<div class="divide-y divide-slate-200">
    @forelse($link->scores as $score)
        <article class="flex flex-wrap items-center justify-between gap-4 py-4">
            <div class="min-w-0"><h3 class="break-words font-bold">{{ $score->student_name_snapshot }}</h3><p class="mt-1 text-sm text-slate-500">{{ $score->student_number_snapshot }}</p><p class="mt-2 text-sm font-semibold {{ $score->status === 'submitted' ? 'text-emerald-700' : 'text-amber-700' }}">{{ ['draft' => 'Belum final', 'submitted' => 'Final terkunci', 'correction' => 'Perlu koreksi'][$score->status] }}{{ $score->total !== null ? ' / '.$score->total : '' }}</p></div>
            @if($score->linkedSession)
                <p class="text-sm text-slate-600">{{ \App\Support\PkpaComprePolicy::coverage($score->linkedSession, $score->linkedSession->external_domain) }} / {{ $score->linkedSession->starts_at->format('H:i') }} - {{ $score->linkedSession->ends_at->format('H:i') }} WIB<br>{{ $score->linkedSession->roomLabel() }}</p>
            @endif
            <a href="{{ route('pkpa-compre.external.score', $score) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg {{ $score->status === 'submitted' ? 'border border-slate-300 text-slate-700' : 'bg-cyan-700 text-white' }} px-5 py-2 text-sm font-bold">{{ $score->status === 'submitted' ? 'Lihat Nilai' : ($score->status === 'correction' ? 'Koreksi Nilai' : 'Isi Nilai') }}</a>
        </article>
    @empty
        <p class="py-4 text-sm text-slate-600">Belum ada jadwal yang terverifikasi.</p>
    @endforelse
</div>
@endsection
