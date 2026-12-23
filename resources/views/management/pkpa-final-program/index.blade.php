@extends('layouts.app')

@section('title', 'Penyelesaian PKPA')
@section('page_title', 'Penyelesaian PKPA')

@section('content')
<div class="space-y-4">
    <x-pkpa.evaluation-nav />

    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-800">{{ $errors->first() }}</div>
    @endif

    <dl class="grid grid-cols-2 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-3 sm:px-6 xl:grid-cols-6">
        @foreach ($summary as $label => $value)
            @php
                $summaryLabels = [
                    'schemes' => 'Skema',
                    'calculations' => 'Perhitungan',
                    'finalized' => 'Difinalisasi',
                    'decisions' => 'Keputusan',
                    'released' => 'Dirilis',
                    'remedial' => 'Remedial',
                ];
            @endphp
            <div class="px-2 py-1">
                <dt class="text-xs font-semibold text-slate-600">{{ $summaryLabels[$label] }}</dt>
                <dd class="text-lg font-bold tabular-nums text-slate-950">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <details class="rounded-lg border border-slate-200 bg-white p-4 sm:px-6" @if($errors->any() && old('code')) open @endif>
        <summary class="cursor-pointer font-semibold">Skema dan Bobot Nilai Akhir</summary>
        <div class="grid gap-6 xl:grid-cols-2">
        <section class="min-w-0 pt-3">
            <h2 class="font-bold">Buat Skema Akhir</h2>
            <div class="mt-4 space-y-4">
                @foreach ($programs as $program)
                    <div class="rounded-2xl border border-slate-100 p-4">
                        <p class="font-black text-slate-900">{{ $program->name }}</p>
                        <p class="text-xs text-slate-500">{{ $program->academic_year }} - {{ $program->domains->count() }} wahana</p>
                        <form method="POST" action="{{ route('management.pkpa-final-schemes.store', $program) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                            @csrf
                            <input name="code" placeholder="Kode skema" class="rounded-2xl border-slate-200 text-sm" required>
                            <input name="name" placeholder="Nama skema akhir" class="rounded-2xl border-slate-200 text-sm" required>
                            <input name="maximum_score" type="number" step="0.01" value="100" class="rounded-2xl border-slate-200 text-sm">
                            <button class="rounded-2xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">Buat Skema</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="min-w-0 pt-3">
            <h2 class="font-bold">Skema Tersimpan</h2>
            <div class="mt-4 space-y-4">
                @foreach ($schemes as $scheme)
                    <div class="rounded-2xl border border-slate-100 p-4">
                        @php $weight = $scheme->components->where('status','active')->sum(fn($c)=>(float)$c->weight_percentage); @endphp
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                            <div>
                                <p class="font-black text-slate-900">{{ $scheme->code }} v{{ $scheme->version_number }}</p>
                                <p class="text-xs text-slate-500">Bobot aktif {{ number_format($weight,2) }}% - {{ $scheme->status }}</p>
                            </div>
                            <form method="POST" action="{{ route('management.pkpa-final-schemes.activate', $scheme) }}">
                                @csrf
                                <button class="rounded-xl bg-cyan-700 px-3 py-2 text-xs font-bold text-white">Aktifkan</button>
                            </form>
                        </div>

                        @if($scheme->status === 'draft')
                            <form method="POST" action="{{ route('management.pkpa-final-components.store', $scheme) }}" class="mt-3 grid gap-2 md:grid-cols-5">
                                @csrf
                                <input name="code" placeholder="Kode" class="rounded-xl border-slate-200 text-xs" required>
                                <input name="name" placeholder="Komponen" class="rounded-xl border-slate-200 text-xs" required>
                                <select name="component_type" class="rounded-xl border-slate-200 text-xs">
                                    <option value="wahana_grade">Nilai Wahana</option>
                                    <option value="custom">Manual</option>
                                </select>
                                <select name="source_practice_domain_id" class="rounded-xl border-slate-200 text-xs">
                                    <option value="">Wahana</option>
                                    @foreach($programs->flatMap->domains->unique('practice_domain_id') as $domain)
                                        <option value="{{ $domain->practice_domain_id }}">{{ $domain->practiceDomain?->name }}</option>
                                    @endforeach
                                </select>
                                <input name="weight_percentage" type="number" step="0.0001" placeholder="Bobot" class="rounded-xl border-slate-200 text-xs" required>
                                <button class="rounded-xl bg-slate-900 px-3 py-2 text-xs font-bold text-white md:col-span-5">Tambah Komponen</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
        </div>
    </details>

    <section class="min-w-0 rounded-lg border border-slate-200 bg-white">
        <header class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4 sm:px-6">
            <h2 class="text-lg font-bold">Kelengkapan dan Nilai Akhir Peserta</h2>
            <a href="{{ route('management.pkpa-final-program.export') }}" class="inline-flex min-h-10 items-center rounded-md border border-slate-300 px-3 text-sm font-semibold text-cyan-800">Ekspor Semua Hasil Akhir</a>
        </header>
        <form method="GET" class="grid items-end gap-3 border-b border-slate-200 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)_auto] sm:px-6">
            <label class="min-w-0 text-sm font-semibold">Program
                <select name="program_id" class="si-input"><option value="">Semua program</option>@foreach($programs as $program)<option value="{{ $program->id }}" @selected(($filters['program_id'] ?? null) == $program->id)>{{ $program->code }}</option>@endforeach</select>
            </label>
            <label class="min-w-0 text-sm font-semibold">Mahasiswa
                <input type="search" name="q" class="si-input" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Nama atau NIM">
            </label>
            <button class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Terapkan</button>
        </form>
        <div class="divide-y divide-slate-200 px-4 sm:px-6">
            @forelse ($enrollments as $enrollment)
                <article class="py-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div>
                            <p class="font-bold text-slate-900">{{ $enrollment->student_name_snapshot }}</p>
                            <p class="text-sm text-slate-600">{{ $enrollment->student_number ?: 'NIM belum tersedia' }} · {{ $enrollment->program?->code }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <form method="POST" action="{{ route('management.pkpa-final-calculations.store', $enrollment) }}">
                                @csrf
                                <button class="rounded-xl bg-cyan-700 px-3 py-2 text-xs font-bold text-white">Hitung Nilai Akhir</button>
                            </form>
                        </div>
                    </div>

                    <details class="mt-3">
                    <summary class="cursor-pointer text-sm font-semibold text-cyan-800">Kelengkapan Wahana ({{ $enrollment->requirements->count() }})</summary>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                        @foreach($enrollment->requirements as $requirement)
                            <div class="rounded-xl bg-slate-50 p-3 text-xs">
                                <p class="font-bold text-slate-800">{{ $requirement->practiceDomain?->name }}</p>
                                <p class="text-slate-500">{{ $requirement->status }}</p>
                                <form method="POST" action="{{ route('management.pkpa-requirements.completion.evaluate', $requirement) }}" class="mt-2">
                                    @csrf
                                    <button class="font-bold text-cyan-700">Periksa Wahana</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                    </details>
                    <details class="mt-2">
                        <summary class="cursor-pointer text-sm font-semibold text-amber-800">Buka Remedial</summary>
                        <form method="POST" action="{{ route('management.pkpa-remedials.store', $enrollment) }}" class="mt-2 flex flex-wrap items-end gap-2">
                            @csrf
                            <label class="min-w-0 flex-1 text-sm font-semibold">Alasan<input name="reason" required class="si-input"></label>
                            <button class="min-h-11 rounded-md border border-amber-500 px-3 text-sm font-bold text-amber-900">Simpan Remedial</button>
                        </form>
                    </details>
                </article>
            @empty
                <p class="py-4 text-sm text-slate-600">Tidak ada peserta yang cocok dengan filter.</p>
            @endforelse
        </div>
        @if($enrollments->hasPages())<div class="border-t border-slate-200 px-4 py-3 sm:px-6">{{ $enrollments->links() }}</div>@endif
    </section>
</div>
@endsection
