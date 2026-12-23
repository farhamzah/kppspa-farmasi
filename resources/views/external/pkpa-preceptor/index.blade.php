@extends('external.pkpa-preceptor.layout')
@section('content')
<div data-workbench class="space-y-4">
    <x-pkpa.score-workbench />
    <div data-score-roster>
    @if($link->closed_at)
        <h1 class="text-xl font-bold">Penilaian Selesai</h1>
        <p class="mt-2 text-sm text-slate-600">Semua nilai pada tautan ini sudah tercatat. Tautan ditutup dan nilai tidak dapat diubah.</p>
    @else
        <header class="border-b border-slate-200 pb-4">
            <h1 class="break-words text-xl font-bold">{{ $link->assessor_name }}</h1>
            <p class="mt-1 break-words text-sm text-slate-600">{{ $link->site?->name }} · {{ \App\Support\PkpaPreceptorAssessment::name($link->rubric_key) }}</p>
        </header>
        <section class="mt-4 rounded-lg border border-slate-200 bg-white p-4 sm:px-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold">Mahasiswa Bimbingan</h2>
                <span class="text-xs font-semibold text-slate-600">{{ $scores->whereIn('status', \App\Support\PkpaPreceptorAssessment::FINAL_STATES)->count() }}/{{ $scores->count() }} nilai selesai</span>
            </div>
            <ul class="mt-2 divide-y divide-slate-200">
                @forelse($scores as $score)
                    @php($final = in_array($score->status, \App\Support\PkpaPreceptorAssessment::FINAL_STATES, true))
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div>
                            <p class="font-semibold">{{ $score->assessment->rotationRun->studentDisplayName() }}</p>
                            <p class="text-sm {{ $final ? 'text-emerald-800' : 'text-slate-600' }}">{{ $final ? 'Selesai' : ($score->status === 'draft' ? 'Draf tersimpan' : 'Belum diisi') }}</p>
                        </div>
                        <a href="{{ route('external-preceptor.pkpa-assessments.scores.show', $score) }}" data-workbench-open="{{ $score->id }}" data-pending="{{ $final ? 'false' : 'true' }}" class="inline-flex min-h-11 items-center rounded-md px-3 text-sm font-semibold {{ $final ? 'border border-slate-300 text-slate-700' : 'bg-cyan-700 text-white' }}">{{ $final ? 'Lihat Nilai' : ($score->status === 'draft' ? 'Lanjutkan' : 'Isi Nilai') }}</a>
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-600">Tidak ada penugasan yang masih tersedia. Hubungi koordinator PKPA.</li>
                @endforelse
            </ul>
        </section>
    @endif
    </div>
</div>
@endsection
