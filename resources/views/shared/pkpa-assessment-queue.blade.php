@section('page_title', 'Nilai per Wahana')
@php
    $groups = $runs->groupBy(fn ($run) => $run->assessmentVenue());
    $finalStates = \App\Support\PkpaPreceptorAssessment::FINAL_STATES;
@endphp
<div class="space-y-4">
    <section class="rounded-lg border border-slate-200 bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold text-slate-950">{{ $title }}</h2>
            <span class="text-sm font-semibold text-slate-600">{{ $runs->unique('student_core_user_id')->count() }} mahasiswa · {{ $groups->count() }} wahana</span>
        </div>
        <nav aria-label="Pilih wahana" class="mt-3 flex flex-wrap gap-2">
            @foreach($groups as $venue => $items)
                <a class="inline-flex min-h-11 items-center gap-2 rounded-md border border-cyan-200 bg-cyan-50 px-3 text-sm font-bold text-cyan-900 hover:bg-cyan-100" href="#wahana-{{ $items->first()->id }}">{{ $venue }} <span class="font-medium">{{ $items->count() }}</span></a>
            @endforeach
        </nav>
    </section>
    @if($errors->any())<p role="alert" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-900">{{ $errors->first() }}</p>@endif
    @forelse($groups as $venue => $items)
        <section id="wahana-{{ $items->first()->id }}" class="scroll-mt-28 rounded-lg border border-slate-200 bg-white">
            <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3">
                <h2 class="font-bold text-slate-950">{{ $venue }}</h2>
            </header>
            <div class="divide-y divide-slate-200">
                @foreach($items->sortBy(fn ($run) => $run->studentDisplayName()) as $run)
                    @php
                        $assessment = $run->rotationAssessment;
                        $scores = $assessment?->assessors->flatMap->scores ?? collect();
                        $periodBlock = $run->assessmentBlockReason();
                    @endphp
                    <article class="p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-sm font-bold text-slate-950">{{ $run->studentDisplayName() }} <span class="font-normal text-slate-600">{{ $run->enrollment?->student_number }}</span></h3>
                                <p class="mt-1 text-xs text-slate-600">{{ $run->practiceSite?->name }} · {{ $run->scheduled_start_date?->format('d/m/Y') }} - {{ $run->scheduled_end_date?->format('d/m/Y') }}</p>
                            </div>
                            @if($scores->isEmpty())
                                <p class="rounded-md bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-900">{{ $assessment ? 'Penugasan penilai perlu diperiksa koordinator' : 'Formulir belum disiapkan koordinator' }}</p>
                            @endif
                        </div>
                        @if($routePrefix === 'internal-supervisor' && $scores->isNotEmpty() && !$periodBlock && ($alert = $run->academicAlert()))
                            <p class="mt-2 text-xs text-slate-600">Catatan akademik: {{ $alert }} Tidak menghalangi penilaian.</p>
                        @endif
                        @foreach($scores as $score)
                            @php
                                $final = in_array($score->status, $finalStates, true);
                                $submittedForm = (string) old('assessment_score_id') === (string) $score->id;
                                $guide = \App\Support\PkpaPreceptorAssessment::supports($score);
                                $savedTotal = $score->raw_score !== null ? number_format((float) $score->raw_score, 2, ',', '.') : null;
                            @endphp
                            @if($periodBlock && !$final)
                                <p class="mt-2 text-sm font-semibold text-slate-600">{{ $periodBlock }}</p>
                            @else
                                <details class="mt-2" @if($submittedForm) open @endif>
                                    <summary class="flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2 text-sm">
                                        <span class="font-semibold {{ $final ? 'text-emerald-800' : 'text-slate-700' }}">
                                            {{ $final ? 'Terkirim dan terkunci' : ($score->status === 'draft' ? 'Draf' : 'Siap dinilai') }}
                                            @if($savedTotal !== null) · {{ $savedTotal }} @endif
                                            @if($venue === 'PBF' && $routePrefix === 'internal-supervisor')
                                                · {{ $guide ? data_get($score->source_summary, 'completed_criteria', 0).'/18 butir' : 'Nilai total manual' }}
                                            @endif
                                            @if($scores->count() > 1) · {{ $score->component_name_snapshot }} @endif
                                        </span>
                                        <span class="font-bold text-cyan-800">{{ $final ? 'Lihat nilai' : ($score->status === 'draft' ? 'Lanjutkan draf' : 'Isi nilai') }} &rsaquo;</span>
                                    </summary>
                                    @if($guide)
                                        @include('shared.pkpa-apotek-assessment-form', ['assignment' => $score->assessor, 'inWorkbench' => true, 'attendanceSummary' => $attendanceSummaries[$score->id] ?? null])
                                    @elseif($final)
                                        <p class="p-3 text-sm">{{ $score->comments ?: 'Tanpa catatan' }}</p>
                                    @else
                                        <form method="POST" action="{{ route($routePrefix.'.pkpa-assessments.scores.save', $score) }}" class="mt-3 grid items-end gap-3 text-sm font-semibold sm:grid-cols-[9rem_1fr] xl:grid-cols-[9rem_1fr_auto_auto]">
                                            @csrf
                                            <input type="hidden" name="assessment_score_id" value="{{ $score->id }}">
                                            <input type="hidden" name="score_version" value="{{ $score->row_version }}">
                                            <label>Nilai (maks. {{ (float) $score->component->maximum_raw_score }})
                                                <input required name="raw_score" type="number" step="0.0001" min="0" max="{{ $score->component->maximum_raw_score }}" value="{{ $submittedForm ? old('raw_score') : $score->raw_score }}" class="si-input">
                                            </label>
                                            <label>Catatan<input name="comments" value="{{ $submittedForm ? old('comments') : $score->comments }}" class="si-input"></label>
                                            <button class="min-h-11 rounded-md border border-slate-300 px-3">Simpan Draf</button>
                                            <button formaction="{{ route($routePrefix.'.pkpa-assessments.scores.submit', $score) }}" class="min-h-11 rounded-md bg-cyan-700 px-3 text-white">Kirim &amp; Kunci</button>
                                        </form>
                                    @endif
                                </details>
                            @endif
                        @endforeach
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <p class="bg-white p-4 text-sm text-slate-600">Belum ada rotasi yang ditugaskan.</p>
    @endforelse
</div>
