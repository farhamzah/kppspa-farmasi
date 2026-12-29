@extends('layouts.app')
@section('title', 'Rekap Nilai PKPA')
@section('page_title', 'Rekap Nilai PKPA')
@section('content')
<div class="space-y-4">
    <x-pkpa.evaluation-nav />
    <nav class="flex gap-4 border-b border-slate-200" aria-label="Jenis rekap">
        @foreach(['grades' => 'Rekap Nilai', 'pending' => 'Proses Belum Selesai'] as $mode => $label)
            <a href="{{ route('management.pkpa-evaluation.index', ['program_id' => $program?->id, 'q' => $search, 'view' => $mode]) }}" class="border-b-2 px-3 py-3 text-sm font-semibold {{ ($pending === ($mode === 'pending')) ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <section class="min-w-0 border border-slate-200 bg-white">
        <header class="flex flex-wrap items-center justify-between gap-3 px-4 py-4">
            <div>
                <h2 class="text-lg font-bold">{{ $pending ? 'Proses Penilaian Belum Selesai' : 'Nilai per mahasiswa' }}</h2>
                <p class="text-sm text-slate-600">{{ $rows->count() }} {{ $pending ? 'proses belum selesai' : 'mahasiswa' }}</p>
            </div>
            @if($program)
                <div class="flex flex-wrap gap-2">
                    <a class="inline-flex min-h-10 items-center rounded-md bg-cyan-700 px-3 text-sm font-semibold text-white hover:bg-cyan-800"
                       target="_blank" rel="noopener noreferrer"
                       href="{{ route('management.pkpa-evaluation.download', ['format' => 'pdf', 'preview' => 1, 'program_id' => $program->id, 'q' => $search, 'view' => $pending ? 'pending' : 'grades']) }}">Pratinjau &amp; Cetak</a>
                    @foreach(['pdf' => 'Unduh PDF', 'excel' => 'Unduh Excel'] as $format => $label)
                        <a class="inline-flex min-h-10 items-center rounded-md border border-cyan-700 px-3 text-sm font-semibold text-cyan-800 hover:bg-cyan-50"
                           href="{{ route('management.pkpa-evaluation.download', ['format' => $format, 'program_id' => $program->id, 'q' => $search, 'view' => $pending ? 'pending' : 'grades']) }}">{{ $label }}</a>
                    @endforeach
                </div>
            @endif
        </header>
        <form method="get" class="grid items-end gap-3 border-y border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-[1fr_1.4fr_auto]">
            <input type="hidden" name="view" value="{{ $pending ? 'pending' : 'grades' }}">
            <label class="min-w-0 text-sm font-semibold">Program
                <select class="si-input min-h-11" name="program_id">
                    @foreach($programs as $option)
                        <option value="{{ $option->id }}" @selected($program?->id === $option->id)>{{ $option->code }}</option>
                    @endforeach
                </select>
            </label>
            <label class="min-w-0 text-sm font-semibold">Mahasiswa
                <input class="si-input min-h-11" type="search" name="q" maxlength="150" value="{{ $search }}" placeholder="Nama atau NIM">
            </label>
            <div class="flex items-center gap-3">
                <button class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Terapkan</button>
                <a class="px-2 text-sm font-semibold text-slate-600" href="{{ route('management.pkpa-evaluation.index', ['program_id' => $program?->id, 'view' => $pending ? 'pending' : 'grades']) }}">Reset</a>
            </div>
        </form>
        @error('q')<p role="alert" class="px-4 py-2 text-rose-800">{{ $message }}</p>@enderror
        @if($pending)
            <div class="max-h-[65vh] overflow-auto" tabindex="0" role="region" aria-label="Proses penilaian belum selesai">
                <table class="w-full min-w-[900px] text-left text-sm">
                    <thead class="sticky top-0 bg-slate-100 text-slate-700"><tr>
                        @foreach(\App\Services\PkpaPendingEvaluationReport::COLUMNS as $heading)<th scope="col" class="px-4 py-3">{{ $heading }}</th>@endforeach
                    </tr></thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($rows as $row)<tr class="align-top hover:bg-slate-50">
                            @foreach($row as $value)<td class="max-w-72 break-words px-4 py-3 {{ $loop->index === 4 ? 'font-semibold text-amber-900' : '' }}">{{ $value }}</td>@endforeach
                        </tr>@empty<tr><td colspan="6" class="p-8 text-slate-600">Tidak ada proses penilaian tertunda pada data yang tercatat sesuai filter.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        @else
        <div class="max-h-[65vh] overflow-auto" tabindex="0" role="region" aria-label="Rekap nilai per mahasiswa">
            <table class="w-full min-w-[960px] text-center text-sm tabular-nums">
                <thead class="sticky top-0 z-20 bg-slate-100 text-slate-700">
                    <tr>
                        <th scope="col" class="sticky left-0 bg-slate-100 px-4 py-3 text-left">Mahasiswa / NIM</th>
                        <th scope="col" class="px-3 py-3 text-left">Penilai wahana</th>
                        @foreach($venues as $name)
                            <th scope="col" class="whitespace-nowrap px-3 py-3">{{ $name }}</th>
                        @endforeach
                        @foreach($stages as $stage)
                            <th scope="col" class="whitespace-nowrap bg-cyan-50 px-3 py-3 text-cyan-900">Sidang {{ $stage }}</th>
                        @endforeach
                    </tr>
                </thead>
                @forelse($rows as $row)
                    <tbody class="border-t border-slate-200 hover:bg-slate-50">
                        @foreach($sources as $source => $label)
                            <tr>
                                @if($loop->first)
                                    <th scope="rowgroup" rowspan="2" class="sticky left-0 z-10 w-52 min-w-40 max-w-52 break-words border-r border-slate-100 bg-white px-4 py-3 text-left font-semibold">
                                        {{ $row['student']->student_name_snapshot }}
                                        <span class="block text-xs font-normal text-slate-600">{{ $row['student']->student_number }}</span>
                                    </th>
                                @endif
                                <th scope="row" class="px-3 py-2 text-left text-xs font-semibold text-slate-600">{{ $label }}</th>
                                @foreach($venues as $code => $name)
                                    <td class="px-3 py-2 font-semibold">
                                        @forelse($row['marks'][$source][$code] ?? [] as $mark)
                                            <span class="block">{{ number_format($mark, 2, ',', '.') }}</span>
                                        @empty
                                            <span class="text-slate-400" aria-label="Belum ada nilai">-</span>
                                        @endforelse
                                    </td>
                                @endforeach
                                @if($loop->first)
                                    @foreach($stages as $stage)
                                        @php($exam = $row['exams'][$stage] ?? null)
                                        <td rowspan="2" class="border-l border-slate-100 px-3 py-2">
                                            @if($exam)
                                                <a class="whitespace-nowrap font-semibold text-cyan-800 underline underline-offset-4"
                                                   href="{{ route('management.pkpa-compre.sessions.show', $exam['session']) }}">{{ $exam['total'] !== null ? number_format($exam['total'], 2, ',', '.') : $exam['sent'].'/4 nilai' }}</a>
                                            @else
                                                <span class="text-slate-400" aria-label="Belum ada jadwal terverifikasi">-</span>
                                            @endif
                                        </td>
                                    @endforeach
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="9" class="p-8 text-slate-600">Tidak ada mahasiswa yang sesuai filter.</td></tr></tbody>
                @endforelse
            </table>
        </div>
        <footer class="border-t border-slate-200 px-4 py-3 text-xs text-slate-600">
            Tanda (-) berarti belum tersedia. Nilai sidang tampil setelah tiga penguji dan ketua sidang mengirim nilai.
        </footer>
        @endif
    </section>
</div>
@endsection
