@php
    $assessorType = $assignment->assessor_type;
    $score->setRelation('assessment', $assignment->assessment);
    $rubricKey = \App\Support\PkpaPreceptorAssessment::keyFor($assignment->assessment->rotationRun);
    $rubricName = \App\Support\PkpaPreceptorAssessment::name($rubricKey);
    $pbfSupervisor = $rubricKey === 'PBF' && $assessorType === 'internal_supervisor';
    $sections = \App\Support\PkpaPreceptorAssessment::sectionsFor($score);
    $levelLabels = \App\Support\PkpaApotekAssessment::levelLabels();
    $summary = $score->source_summary ?? [];
    $savedCriteria = data_get($summary, 'criteria', []);
    $feedback = data_get($summary, 'feedback', []);
    $recommendations = data_get($summary, 'recommendations', []);
    $attendance = $attendanceSummary ?? data_get($summary, 'attendance', []);
    $periodBlock = $assignment->assessment->rotationRun->assessmentBlockReason();
    $waitingForCompletion = !in_array($score->status, ['submitted', 'approved', 'locked'], true) && $periodBlock !== null;
    $locked = $waitingForCompletion || $assignment->status === 'replaced' || in_array($score->status, ['submitted', 'approved', 'locked'], true);
    if (in_array($score->status, ['submitted', 'approved', 'locked'], true)) {
        $attendance = data_get($summary, 'attendance', $attendance);
    }
    $formId = 'assessment-form-'.$score->id;
    $compact = $inWorkbench ?? false;
    $isSubmittedForm = (string) old('assessment_score_id') === (string) $score->id;
@endphp

@if(in_array($score->status, ['submitted', 'approved', 'locked'], true) && empty($savedCriteria))
    <section class="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-base font-bold text-emerald-900">Riwayat Penilaian {{ $rubricName }}</h3>
            <span class="text-sm font-bold text-emerald-800">Terkirim dan terkunci</span>
        </div>
        <p class="mt-3 text-2xl font-black text-emerald-900">{{ number_format((float) $score->raw_score, 2) }} / {{ $score->component?->maximum_raw_score }}</p>
        <p class="mt-2 text-sm text-emerald-800">Nilai sebelumnya dicatat sebagai total, tanpa rincian butir rubrik.</p>
        @if($score->comments)<p class="mt-3 whitespace-pre-line break-words text-sm text-slate-700">{{ $score->comments }}</p>@endif
        @if(data_get($summary, 'basis'))<p class="mt-3 whitespace-pre-line break-words text-sm text-slate-700">Dasar pencatatan: {{ data_get($summary, 'basis') }}</p>@endif
    </section>
@else
<details class="mt-3 overflow-clip rounded-lg border border-slate-200 bg-white" @if($compact || $isSubmittedForm || in_array($routePrefix, ['management', 'external-preceptor'], true)) open @endif>
    <summary class="cursor-pointer list-none items-center justify-between gap-3 bg-slate-50 px-4 py-4 marker:hidden sm:px-5 {{ $compact ? 'hidden' : 'flex' }}">
        <span>
            <span class="block text-sm font-black text-slate-950">{{ $locked ? 'Lihat Penilaian' : 'Isi Penilaian' }} {{ $rubricName }}</span>
            <span class="mt-1 block text-xs text-slate-500">{{ $waitingForCompletion ? $periodBlock : ($locked ? 'Nilai sudah dikirim dan terkunci.' : 'Rubrik resmi, nilai otomatis, dan umpan balik.') }}</span>
        </span>
        <span class="rounded-xl {{ $waitingForCompletion ? 'bg-amber-50 text-amber-700' : ($locked ? 'bg-emerald-50 text-emerald-700' : 'bg-cyan-700 text-white') }} px-4 py-2 text-xs font-black">{{ $waitingForCompletion ? 'Belum dibuka' : ($locked ? 'Terkirim' : (($score->status === 'draft') ? 'Lanjutkan Draf' : 'Mulai')) }}</span>
    </summary>
<form id="{{ $formId }}" method="POST" action="{{ route($routePrefix.'.pkpa-assessments.scores.save', ['score' => $score] + ($backFilters ?? [])) }}" class="border-t border-slate-200" data-assessment-form data-assessment-locked="{{ $locked ? 'true' : 'false' }}">
    @csrf
    <input type="hidden" name="assessment_score_id" value="{{ $score->id }}">
    <input type="hidden" name="score_version" value="{{ $score->row_version }}">
    @if($waitingForCompletion)
        <div class="border-b border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900 sm:px-5">
            <p class="font-black">Penilaian belum dapat diisi.</p>
            <p class="mt-1">{{ $periodBlock }}</p>
        </div>
    @endif
    @if(data_get($summary, 'requires_replacement_supervisor_review'))
        <div class="border-b border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900 sm:px-5">
            <p class="font-black">Draf dialihkan dari pembimbing sebelumnya</p>
            <p class="mt-1">Periksa kembali seluruh skor, komentar, dan rekomendasi. Anda dapat memperbaikinya sebelum menekan Kirim &amp; Kunci.</p>
        </div>
    @endif
    <div class="border-b border-slate-200 bg-slate-50 px-4 py-4 sm:px-5">
        <div class="flex gap-3 {{ $compact ? 'flex-wrap items-center justify-between' : 'flex-col lg:flex-row lg:items-center lg:justify-between' }}">
            <div>
                <p class="text-sm font-black text-slate-950">Rubrik Penilaian PKPA {{ $rubricName }}</p>
                @if($assessorType === 'field_supervisor')
                    <p class="mt-1 text-xs text-slate-500">{{ \App\Support\PkpaPreceptorAssessment::reference($rubricKey) }}</p>
                @elseif($pbfSupervisor)
                    <p class="mt-1 text-sm text-slate-600">Pembimbing Dalam · 7 kelompok · 18 butir · Bobot 100%</p>
                    <p class="mt-1 text-sm font-semibold text-cyan-800"><span data-pbf-count>{{ $summary['completed_criteria'] ?? 0 }}</span> dari 18 butir terisi</p>
                    @if($locked && ($summary['completed_criteria'] ?? 0) === 18 && $score->raw_score !== null)
                        @php $grade = \App\Support\PkpaComprePolicy::grade((float) $score->raw_score); @endphp
                        <p class="mt-1 font-bold text-emerald-800">Huruf mutu pembimbing: {{ $grade['letter'] }} ({{ $grade['points'] }})</p>
                    @endif
                @else
                    <p class="mt-1 text-xs text-slate-600">Pembimbing Dalam · Lampiran {{ \App\Support\PkpaSupervisorRubric::APPENDICES[$rubricKey] }} · {{ count(array_merge(...array_column($sections, 'criteria'))) }} butir @if($rubricKey === 'IND') · Rata-rata per kelompok @endif</p>
                @endif
                @unless($compact)
                    <p class="mt-1 text-sm text-slate-600">Pilih skor 1–5 pada setiap butir. Buka panduan skor bila memerlukan rincian.</p>
                @endunless
            </div>
            <div class="flex items-center gap-3">
                <span class="text-xs font-bold uppercase text-slate-500">{{ $waitingForCompletion ? 'Belum siap' : ($locked ? 'Nilai terkunci' : 'Nilai sementara') }}</span>
                <output class="min-w-20 rounded-xl bg-cyan-700 px-4 py-2 text-center text-xl font-black text-white" data-assessment-total>{{ number_format((float) ($score->raw_score ?? 0), 2) }}</output>
            </div>
        </div>
        <div class="mt-3 flex flex-wrap gap-2 text-xs font-bold text-slate-600">
            @foreach($levelLabels as $value => $label)
                <span class="rounded-full border border-slate-200 bg-white px-3 py-1">{{ $value }} · {{ $label }}</span>
            @endforeach
        </div>
    </div>

    @if($assessorType === 'field_supervisor' && $rubricKey === 'APT')
        <div class="border-b border-cyan-100 bg-cyan-50 px-4 py-4 sm:px-5">
            <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-sm font-black text-cyan-950">Kehadiran dari presensi mahasiswa</p>
                    <p class="mt-1 text-sm text-cyan-800">{{ data_get($attendance, 'present_days', 0) }} dari {{ data_get($attendance, 'expected_days', 0) }} hari terpenuhi · {{ number_format((float) data_get($attendance, 'percentage', 0), 1) }}% · {{ data_get($attendance, 'late_days', 0) }} kali terlambat</p>
                </div>
                <span class="w-fit rounded-xl bg-white px-4 py-2 text-sm font-black text-cyan-800">Skor otomatis: {{ data_get($attendance, 'score', 1) }}/5</span>
            </div>
            <p class="mt-2 text-xs text-cyan-700">Skor membaca presensi berstatus disetujui{{ data_get($attendance, 'schedule_start_time') ? ' dan membandingkan jam masuk dengan jadwal '.$attendance['schedule_start_time'] : '' }}. Selesaikan validasi presensi sebelum mengirim dan mengunci penilaian.</p>
        </div>
    @endif

    <div class="divide-y divide-slate-200">
        @foreach($sections as $section)
            <section class="px-4 sm:px-5 {{ $compact ? 'py-3' : 'py-5' }}" @if($pbfSupervisor) data-pbf-section @endif>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-base font-black text-slate-950">{{ $section['title'] }}</h3>
                    @if($pbfSupervisor)
                        <span class="text-sm font-semibold tabular-nums text-cyan-800">Subtotal <output data-pbf-subtotal>{{ number_format((float) data_get($summary, 'sections.'.$loop->index.'.score', 0), 2) }}</output> / {{ $section['weight'] }}</span>
                    @else
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">Bobot {{ $section['weight'] }}%</span>
                    @endif
                </div>
                @if($pbfSupervisor)
                    <details class="mt-2">
                        <summary class="cursor-pointer text-sm font-semibold text-cyan-800">Panduan skor {{ $section['title'] }}</summary>
                        <dl class="mt-2 divide-y divide-slate-200 bg-slate-50 px-3 text-sm">
                            @foreach($section['criteria'][0]['rubric'] as $value => $description)
                                <div class="grid gap-1 py-2 sm:grid-cols-[10rem_minmax(0,1fr)]">
                                    <dt class="font-bold">{{ $value }} · {{ $levelLabels[$value] }}</dt><dd>{{ $description }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                @endif
                <div class="mt-4 divide-y divide-slate-100">
                    @foreach($section['criteria'] as $criterion)
                        @php
                            $savedValue = $criterion['automatic']
                                ? data_get($attendance, 'score', 1)
                                : ($isSubmittedForm ? old('criteria.'.$criterion['code'], $savedCriteria[$criterion['code']] ?? null) : ($savedCriteria[$criterion['code']] ?? null));
                        @endphp
                        <div class="{{ $compact ? 'py-2.5' : 'py-4' }} first:pt-0 last:pb-0" data-criterion data-weight="{{ $criterion['weight'] }}">
                            <div class="flex flex-col gap-2 {{ $compact ? 'sm:flex-row sm:items-center sm:justify-between' : 'xl:flex-row xl:items-center xl:justify-between' }}">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-sm font-bold text-slate-800">{{ $criterion['name'] }}</p>
                                        @unless($rubricKey === 'IND' && $assessorType === 'internal_supervisor')
                                            <span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-slate-500">{{ $criterion['weight'] }}%</span>
                                        @endunless
                                        @if($criterion['automatic'])
                                            <span class="rounded-full bg-cyan-50 px-2 py-1 text-xs font-bold text-cyan-700">Otomatis</span>
                                        @endif
                                    </div>
                                </div>
                                @if($criterion['automatic'])
                                    <div class="grid h-11 w-14 place-items-center rounded-xl border-2 border-cyan-600 bg-cyan-50 text-sm font-black text-cyan-800" data-auto-score="{{ $savedValue }}">{{ $savedValue }}</div>
                                @else
                                    <div class="grid w-full max-w-[244px] shrink-0 grid-cols-5 gap-1.5" role="radiogroup" aria-label="Skor {{ $criterion['name'] }}">
                                        @foreach($levelLabels as $value => $label)
                                            <label class="cursor-pointer" @if($pbfSupervisor) title="{{ $label }}: {{ $criterion['rubric'][$value] }}" @endif>
                                                @if($pbfSupervisor)<span class="sr-only">{{ $label }}: {{ $criterion['rubric'][$value] }}</span>@endif
                                                <input class="peer sr-only" type="radio" name="criteria[{{ $criterion['code'] }}]" value="{{ $value }}" @checked((string) $savedValue === (string) $value) @disabled($locked) @if(!$locked) required @endif>
                                                <span class="grid h-11 w-full place-items-center rounded-xl border border-slate-200 bg-white text-sm font-black text-slate-600 transition peer-checked:border-cyan-700 peer-checked:bg-cyan-700 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-cyan-500">{{ $value }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            @if($pbfSupervisor)
                                @php $note = $isSubmittedForm ? old('criterion_notes.'.$criterion['code']) : data_get($summary, 'criterion_notes.'.$criterion['code']); @endphp
                                @if(!$locked || filled($note))
                                    <details @if(filled($note)) open @endif class="mt-1">
                                        <summary class="cursor-pointer text-xs font-semibold text-cyan-800">Catatan butir</summary>
                                        <textarea name="criterion_notes[{{ $criterion['code'] }}]" rows="2" maxlength="1000" aria-label="Catatan {{ $criterion['name'] }}" class="mt-2 w-full rounded-md border border-slate-300 p-2 text-sm" @disabled($locked)>{{ $note }}</textarea>
                                    </details>
                                @endif
                            @else
                            <details class="mt-3">
                                <summary class="cursor-pointer text-xs font-bold text-cyan-700">Lihat panduan skor</summary>
                                <div class="mt-2 grid gap-2 lg:grid-cols-5">
                                    @foreach($criterion['rubric'] as $value => $description)
                                        <div class="rounded-xl bg-slate-50 px-3 py-2 text-xs leading-5 text-slate-600"><span class="font-black text-slate-900">{{ $value }} · {{ $levelLabels[$value] }}</span><br>{{ $description }}</div>
                                    @endforeach
                                </div>
                            </details>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>

    <section class="border-t border-slate-200 bg-slate-50 px-4 py-5 sm:px-5">
        <h3 class="text-base font-black text-slate-950">Catatan dan Umpan Balik</h3>
        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            <label class="grid min-w-0 gap-2"><span class="text-sm font-bold text-slate-700">Kelebihan Mahasiswa</span><textarea name="strengths" rows="4" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" @disabled($locked)>{{ $isSubmittedForm ? old('strengths', $feedback['strengths'] ?? '') : ($feedback['strengths'] ?? '') }}</textarea></label>
            <label class="grid min-w-0 gap-2"><span class="text-sm font-bold text-slate-700">Hal yang Perlu Ditingkatkan</span><textarea name="improvements" rows="4" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" @disabled($locked)>{{ $isSubmittedForm ? old('improvements', $feedback['improvements'] ?? '') : ($feedback['improvements'] ?? '') }}</textarea></label>
            <label class="grid min-w-0 gap-2"><span class="text-sm font-bold text-slate-700">Saran Pengembangan</span><textarea name="development_suggestions" rows="4" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" @disabled($locked)>{{ $isSubmittedForm ? old('development_suggestions', $feedback['development_suggestions'] ?? '') : ($feedback['development_suggestions'] ?? '') }}</textarea></label>
        </div>
        <label class="mt-4 grid gap-2"><span class="text-sm font-bold text-slate-700">Komentar Tambahan</span><textarea name="overall_comments" rows="3" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" @disabled($locked)>{{ $isSubmittedForm ? old('overall_comments', $score->comments) : $score->comments }}</textarea></label>
    </section>

    <section class="border-t border-slate-200 px-4 py-5 sm:px-5">
        <h3 class="text-base font-black text-slate-950">Rekomendasi</h3>
        <p class="mt-1 text-sm text-slate-500">Wajib dilengkapi sebelum penilaian dikirim dan dikunci.</p>
        <div class="mt-4 grid gap-3 lg:grid-cols-3">
            @foreach([
                'competency_met' => 'Kompetensi PKPA '.$rubricName.' terpenuhi',
                'portfolio_accepted' => 'Portofolio layak diterima',
                'final_exam_recommended' => 'Layak mengikuti ujian/seminar akhir',
            ] as $key => $label)
                <fieldset class="rounded-xl border border-slate-200 p-3">
                    <legend class="px-1 text-sm font-bold text-slate-700">{{ $label }}</legend>
                    <div class="mt-2 flex gap-2">
                        @foreach(['yes' => 'Ya', 'no' => 'Tidak'] as $value => $text)
                            @php $recommendationValue = $isSubmittedForm ? old('recommendations.'.$key, $recommendations[$key] ?? null) : ($recommendations[$key] ?? null); @endphp
                            <label class="flex-1 cursor-pointer"><input class="peer sr-only" type="radio" name="recommendations[{{ $key }}]" value="{{ $value }}" @checked($recommendationValue === $value) @disabled($locked) @if(!$locked) required @endif><span class="block rounded-lg border border-slate-200 px-3 py-2 text-center text-sm font-bold text-slate-600 peer-checked:border-cyan-700 peer-checked:bg-cyan-50 peer-checked:text-cyan-800">{{ $text }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
    </section>

    @if($routePrefix === 'management')
        <section class="border-t border-slate-200 px-4 py-5 sm:px-5">
            <label class="grid gap-2"><span class="text-sm font-bold text-slate-700">Dasar pencatatan oleh koordinator</span><textarea name="recording_basis" rows="2" maxlength="1500" required class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" @disabled($locked)>{{ old('recording_basis', data_get($summary, 'basis')) }}</textarea></label>
        </section>
    @endif
    @unless($locked)
    <div data-score-actions class="sticky bottom-0 flex flex-col gap-3 border-t border-slate-200 bg-white/95 px-4 py-4 backdrop-blur sm:flex-row sm:items-center sm:justify-between sm:px-5">
        @if($pbfSupervisor)
            <p class="text-sm font-semibold text-cyan-900" aria-live="polite"><span data-pbf-count>{{ $summary['completed_criteria'] ?? 0 }}</span>/18 butir · Nilai sementara <output data-pbf-total>{{ number_format((float) ($score->raw_score ?? 0), 2) }}</output> / 100</p>
        @else
            <p class="text-xs text-slate-500">Draf masih dapat diperbaiki. Setelah dikirim, nilai terkunci.</p>
        @endif
        <div class="flex flex-wrap gap-2">
            <button data-score-save formnovalidate class="rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm font-bold text-slate-700" @disabled($locked)>Simpan Draf</button>
            <button data-score-submit formaction="{{ route($routePrefix.'.pkpa-assessments.scores.submit', ['score' => $score] + ($backFilters ?? [])) }}" class="rounded-xl bg-cyan-700 px-5 py-3 text-sm font-black text-white" @disabled($locked)>Kirim & Kunci</button>
        </div>
    </div>
    @endunless
</form>
</details>
@endif
