@extends('layouts.app')
@section('title', 'Rekap Penilaian Preseptor')
@section('page_title', 'Penilaian Preseptor')
@section('content')
@php
    $venues = \App\Services\PkpaPortfolioUploadReport::WAHANA;
    $finalStates = \App\Support\PkpaPreceptorAssessment::FINAL_STATES;
@endphp
<div class="space-y-4" @if($tab === 'matrix') data-workbench @endif>
    <x-pkpa.evaluation-nav />
    <section class="min-w-0 rounded-lg border border-slate-200 bg-white">
        <nav aria-label="Penilaian Preseptor" class="flex flex-wrap gap-x-5 border-b border-slate-200 px-4 sm:px-6">
            <a class="inline-flex min-h-11 items-center text-sm font-semibold text-slate-600" href="{{ route('management.pkpa-assessments.index', ['program_id' => $programId ?: null]) }}">Nilai Wahana</a>
            @foreach(['matrix' => 'Rekap Preseptor', 'links' => 'Tautan Preseptor'] as $key => $label)
                <a href="{{ route('management.pkpa-preceptor.index', ['program_id' => $programId ?: null, 'tab' => $key]) }}"
                   @if($tab === $key) aria-current="page" @endif
                   class="inline-flex min-h-11 items-center border-b-2 text-sm font-semibold {{ $tab === $key ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" class="grid items-end gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_auto] sm:px-6">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="min-w-0 text-sm font-semibold">Program PKPA
                <select name="program_id" class="si-input">
                    @forelse($programs as $program)<option value="{{ $program->id }}" @selected($programId === $program->id)>{{ $program->code }}</option>
                    @empty<option value="">Belum ada program</option>@endforelse
                </select>
            </label>
            @if($tab === 'matrix')
                <label class="min-w-0 text-sm font-semibold">Mahasiswa
                    <input type="search" name="q" class="si-input" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Nama atau NIM">
                </label>
            @endif
            <button class="min-h-11 justify-self-start rounded-md bg-cyan-700 px-4 text-sm font-semibold text-white">Terapkan</button>
        </form>
    </section>
    @if($errors->any())<p role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">{{ $errors->first() }}</p>@endif

    @if($tab === 'matrix')
    <x-pkpa.score-workbench />
    <section class="min-w-0 rounded-lg border border-slate-200 bg-white" data-score-roster>
        <header class="flex flex-wrap items-center justify-between gap-2 px-4 py-4 sm:px-6">
            <h2 class="text-lg font-bold">Nilai Preseptor per Mahasiswa</h2>
            <p class="text-sm text-slate-600">{{ $students->total() }} mahasiswa</p>
        </header>
        <div class="relative isolate max-h-[min(68dvh,40rem)] max-w-full overflow-auto border-t border-slate-200" tabindex="0" role="region" aria-label="Matriks nilai preseptor">
            <table class="pkpa-upload-matrix w-full min-w-[55rem] table-fixed text-sm">
                <colgroup><col class="w-36 sm:w-48">@foreach($venues as $label)<col>@endforeach</colgroup>
                <thead class="sticky top-0 z-20 bg-slate-100">
                    <tr><th scope="col" class="sticky left-0 bg-slate-100 text-left">Mahasiswa / NIM</th>@foreach($venues as $label)<th scope="col" class="text-center">{{ $label }}</th>@endforeach</tr>
                </thead>
                <tbody>
                    @forelse($students as $student)
                        <tr>
                            <th scope="row" class="sticky left-0 z-10 bg-white text-left whitespace-normal">
                                {{ $student->student_name_snapshot ?: 'Nama belum tersedia' }}
                                <span class="block text-xs font-normal text-slate-600">{{ $student->student_number }}</span>
                            </th>
                            @foreach($venues as $code => $label)
                                <td class="text-center whitespace-normal">
                                    @forelse($scores->get($student->id)?->get($code, []) ?? [] as $score)
                                        @php
                                            $final = in_array($score->status, $finalStates, true);
                                            $method = data_get($score->source_summary, 'method');
                                            $rubricKey = \App\Support\PkpaPreceptorAssessment::keyFor($score->assessment->rotationRun);
                                            $itemCount = $rubricKey ? array_sum(array_map(fn ($section) => count($section['criteria']), \App\Support\PkpaPreceptorAssessment::sections($rubricKey))) : 0;
                                            $ready = ! $score->assessment->scheme?->require_academic_readiness
                                                || $score->assessment->rotationRun->academicReadinessReviews->sortByDesc('reviewed_at')->first()?->status === 'ready_for_assessment';
                                        @endphp
                                        <a class="my-0.5 inline-flex flex-col items-center rounded-md border border-slate-200 px-2 py-2 text-xs font-semibold text-cyan-800 hover:border-cyan-600"
                                           data-workbench-open="{{ $score->id }}" data-venue="{{ $code }}" data-pending="{{ $ready && ! $final ? 'true' : 'false' }}"
                                           href="{{ route('management.pkpa-assessments.scores.show', ['score' => $score, 'from' => 'preceptor', 'program_id' => $programId, 'q' => $filters['q'] ?? null, 'page' => $students->currentPage()]) }}">
                                            @if($code === 'PEM' && $rubricKey)<span class="text-slate-600">{{ \App\Support\PkpaPreceptorAssessment::name($rubricKey) }}</span>@endif
                                            @if(($scores->get($student->id)?->get($code)?->count() ?? 0) > 1)
                                                <span class="text-slate-600">{{ $score->assessment->rotationRun->practiceSite?->name }}</span>
                                            @endif
                                            <span>{{ $final ? number_format((float) $score->raw_score, 2, ',', '.').' / '.(float) $score->component?->maximum_raw_score : ($ready ? ($score->status === 'draft' ? 'Lanjutkan Draf' : 'Catat Nilai') : 'Belum Siap Dinilai') }}</span>
                                            @if($final)
                                                <span class="text-slate-600">{{ match($method) {
                                                    'manual_hardcopy_total' => 'Total lembar fisik',
                                                    'manual_coordinator' => 'Dicatat koordinator',
                                                    'preceptor_link' => 'Tautan preseptor',
                                                    default => 'Terkunci',
                                                } }}</span>
                                                @if(data_get($score->source_summary, 'total_criteria'))
                                                    <span class="text-slate-600">{{ data_get($score->source_summary, 'completed_criteria') }}/{{ data_get($score->source_summary, 'total_criteria') }} butir</span>
                                                @endif
                                            @elseif($itemCount)
                                                <span class="text-slate-600">{{ data_get($score->source_summary, 'completed_criteria', 0) }}/{{ $itemCount }} butir</span>
                                            @endif
                                        </a>
                                    @empty
                                        <span class="text-slate-400" aria-label="Tidak ada formulir nilai">–</span>
                                    @endforelse
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($venues) + 1 }}">Tidak ada mahasiswa sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($students->hasPages())<div class="px-4 py-3 sm:px-6">{{ $students->links() }}</div>@endif
    </section>
    @else
        @if(session('preceptor_access_url'))
            <section class="rounded-lg border border-cyan-200 bg-cyan-50 p-4">
                <label class="block text-sm font-bold" for="preceptor-access-url">Tautan Pribadi Preseptor</label>
                <div class="mt-2 flex flex-wrap gap-2">
                    <input id="preceptor-access-url" readonly value="{{ session('preceptor_access_url') }}" class="min-h-11 min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-3 text-sm">
                    <button type="button" id="copy-preceptor-access" class="rounded-md bg-cyan-700 px-4 py-2 text-sm font-semibold text-white">Salin Tautan</button>
                </div>
                <p class="mt-2 text-xs text-slate-700">Bagikan hanya kepada preseptor yang ditugaskan. Tautan ini tidak ditampilkan kembali.</p>
            </section>
            <script>
                document.getElementById('copy-preceptor-access').addEventListener('click', async function () {
                    const input = document.getElementById('preceptor-access-url');
                    try { await navigator.clipboard.writeText(input.value); this.textContent = 'Tersalin'; }
                    catch (_) { input.focus(); input.select(); }
                });
            </script>
        @endif
        <section class="rounded-lg border border-slate-200 bg-white p-4 sm:px-6">
            <h2 class="text-lg font-bold">Preseptor Siap Dibagikan Tautan</h2>
            <div class="mt-2 divide-y divide-slate-200">
                @forelse($groups as $group)
                    @php
                        $sample = $group->first();
                        $run = $sample->assessment->rotationRun;
                    @endphp
                    <details class="py-3">
                        <summary class="cursor-pointer text-sm font-semibold">{{ $sample->assessor->name_snapshot }} · {{ $run->practiceSite?->name }} · {{ $group->pluck('assessment.rotationRun.pkpa_enrollment_id')->unique()->count() }} mahasiswa</summary>
                        <form method="POST" action="{{ route('management.pkpa-preceptor.issue') }}" class="mt-3" onsubmit="return confirm('Buat tautan untuk daftar terpilih? Tautan aktif sebelumnya untuk penempatan ini akan dicabut.')">
                            @csrf
                            <input type="hidden" name="program_id" value="{{ $programId }}">
                            <input type="hidden" name="score_id" value="{{ $sample->id }}">
                            <fieldset class="max-h-64 overflow-auto">
                                <legend class="mb-1 text-xs font-semibold text-slate-600">Mahasiswa pada tautan</legend>
                                @foreach($group as $score)
                                    <label class="flex min-h-10 items-center gap-2 text-sm"><input type="checkbox" name="score_ids[]" value="{{ $score->id }}" checked class="accent-cyan-700">{{ $score->assessment->rotationRun->studentDisplayName() }}</label>
                                @endforeach
                            </fieldset>
                            <button class="mt-3 min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-semibold text-white">Buat Tautan Terpilih</button>
                        </form>
                    </details>
                @empty
                    <p class="py-3 text-sm text-slate-600">Belum ada formulir preseptor yang siap diisi melalui tautan.</p>
                    <a href="{{ route('management.pkpa-assessments.index', ['tab' => 'prepare', 'program_id' => $programId ?: null]) }}" class="text-sm font-semibold text-cyan-800 hover:underline">Buka Siapkan Penilaian</a>
                @endforelse
            </div>
        </section>
        <section class="rounded-lg border border-slate-200 bg-white p-4 sm:px-6">
            <h2 class="text-lg font-bold">Riwayat Tautan</h2>
            <ul class="mt-2 divide-y divide-slate-200">
                @forelse($issuedLinks as $link)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                        <div>
                            <p class="font-semibold">{{ $link->assessor_name }} · {{ $link->site?->name }}</p>
                            <p class="text-slate-600">{{ $link->revoked_at ? 'Dicabut' : (($link->closed_at || $link->final_count === $link->scores_count) ? 'Ditutup / lengkap' : 'Aktif') }} · {{ $link->final_count }}/{{ $link->scores_count }} nilai terkirim</p>
                        </div>
                        @if($link->isOpen() && $link->final_count < $link->scores_count)
                            <form method="POST" action="{{ route('management.pkpa-preceptor.revoke', $link) }}" onsubmit="return confirm('Cabut tautan ini? Nilai tersimpan tetap ada.')">
                                @csrf<button class="min-h-10 rounded-md border border-rose-300 px-3 font-semibold text-rose-800">Cabut Tautan</button>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="py-3 text-sm text-slate-600">Belum ada tautan yang dibuat.</li>
                @endforelse
            </ul>
            @if($issuedLinks->hasPages())<div class="mt-2">{{ $issuedLinks->links() }}</div>@endif
        </section>
    @endif
</div>
@endsection
