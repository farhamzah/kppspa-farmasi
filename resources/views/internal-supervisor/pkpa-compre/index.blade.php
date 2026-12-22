@extends('layouts.app')
@section('title', 'Penilaian Komprehensif')
@section('content')
<section class="bg-white p-4 sm:p-6">
    <h2 class="mb-4 text-xl font-bold">Penugasan Sidang Saya</h2>
    <div class="divide-y divide-slate-200">
        @forelse($scores as $score)
            <article class="flex flex-wrap items-center justify-between gap-4 py-4">
                <div><h3 class="font-bold">{{ $score->student_name_snapshot }} <small class="font-normal text-slate-600">{{ $score->student_number_snapshot }}</small></h3>
                    <p class="text-sm">{{ \App\Support\PkpaComprePolicy::coverage($score->compreSession, $score->panel_slot) }} / {{ $score->compreSession->starts_at->format('d/m/Y H:i') }} WIB</p>
                    <p class="text-sm text-slate-600">{{ $score->compreSession->roomLabel() }} / {{ ['draft'=>'Draf', 'correction'=>'Dalam koreksi', 'submitted'=>'Final terkunci'][$score->status] }}</p>
                </div>
                <a class="rounded-lg bg-cyan-700 px-4 py-2 text-sm font-bold text-white" href="{{ route('pkpa-compre.internal.show', $score) }}">{{ $score->status === 'submitted' ? 'Lihat Nilai' : 'Isi Nilai' }}</a>
            </article>
        @empty
            <p class="py-4 text-sm text-slate-600">Belum ada penugasan sidang komprehensif.</p>
        @endforelse
    </div>
    {{ $scores->links() }}
</section>
@endsection
