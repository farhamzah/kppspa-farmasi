@extends('layouts.app')
@section('title','Detail Jadwal Ujian - '.config('app.name'))
@section('page_title','Detail Jadwal Ujian Alur Lama')
@section('content')
<div class="space-y-4">
<x-pkpa.legacy-evaluation-nav />
<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,360px)]">
    <x-ui.card>
        <p class="text-sm text-slate-500">{{ $exam->assignment->student->user->name }} | {{ $exam->assignment->student->nim ?: '-' }}</p>
        <h2 class="mt-1 text-2xl font-bold text-slate-950">{{ $exam->assignment->place->name }}</h2>
        <span class="mt-3 inline-flex rounded-full px-3 py-1 text-xs font-semibold ring-1 {{ $exam->statusBadgeClass() }}">{{ $exam->statusLabel() }}</span>
        <div class="mt-5 grid gap-4 md:grid-cols-2"><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Jadwal</p><p class="font-bold">{{ $exam->scheduleLabel() }}</p></div><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Mode</p><p class="font-bold">{{ $exam->modeLabel() }}</p></div><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Pembimbing</p><p class="font-bold">{{ $exam->supervisor ? lecturer_display_name($exam->supervisor) : '-' }}</p></div><div class="rounded-xl bg-slate-50 p-4"><p class="text-xs text-slate-500">Penguji</p><p class="font-bold">{{ $exam->examinerNamesLabel() }}</p></div></div>
        <p class="mt-4 text-sm text-slate-600">Ruangan: {{ $exam->room ?: '-' }} | Link: {{ $exam->meeting_link ?: '-' }}</p>
    </x-ui.card>
    <aside class="space-y-5">
        <x-ui.card>
            <h3 class="font-bold">Tindakan Jadwal</h3>
            @if($exam->canBeRescheduled())
                <a href="{{ route('management.exams.edit',$exam) }}" class="mt-3 block rounded-lg bg-cyan-700 px-4 py-2 text-center text-sm font-semibold text-white">Edit Jadwal</a>
                @if($exam->status === 'dijadwalkan')
                    <form method="POST" action="{{ route('management.exams.complete',$exam) }}" class="mt-4">@csrf<button class="w-full rounded-lg border border-emerald-600 px-4 py-2 text-sm font-semibold text-emerald-800">Tandai Selesai</button></form>
                @endif
            @endif
            @if($exam->canBeCancelled())
                <details class="mt-4"><summary class="cursor-pointer text-sm font-semibold text-rose-800">Batalkan Jadwal</summary>
                    <form method="POST" action="{{ route('management.exams.cancel',$exam) }}" class="mt-2">@csrf<label class="text-sm font-semibold">Alasan pembatalan<input name="reason" required class="si-input"></label><button class="mt-2 rounded-md bg-red-700 px-4 py-2 text-sm font-semibold text-white">Konfirmasi Batal</button></form>
                </details>
            @else
                <p class="mt-2 text-sm text-slate-600">Tidak ada tindakan untuk status {{ $exam->statusLabel() }}.</p>
            @endif
        </x-ui.card>
    </aside>
</div>
</div>
@endsection
