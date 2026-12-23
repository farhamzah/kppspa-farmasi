@php
    $run = $score->assessment->rotationRun;
    $locked = in_array($score->status, ['submitted', 'approved', 'locked'], true);
    $ready = !$score->assessment->scheme?->require_academic_readiness || $run->academicReadinessReviews->sortByDesc('reviewed_at')->first()?->status === 'ready_for_assessment';
    $label = $score->assessor->assessor_type === 'field_supervisor' ? 'Preseptor' : 'Pembimbing Dalam';
    $backFilters = request()->only('program_id', 'domain_id', 'q', 'page', 'from');
    $fieldScore = $score->assessor->assessor_type === 'field_supervisor';
    $hardcopy = data_get($score->source_summary, 'method') === 'manual_hardcopy_total';
@endphp
<div class="mx-auto max-w-6xl space-y-4">
    <header class="border-b border-slate-200 pb-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 data-score-student class="text-xl font-bold text-slate-950">{{ $run->studentDisplayName() }}</h2>
            <span class="rounded-full px-3 py-1 text-sm font-bold {{ $locked ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $locked ? 'Terkirim dan terkunci' : 'Draf' }}</span>
        </div>
        <p class="mt-1 break-words text-sm text-slate-600">Penilaian {{ $label }} · {{ $run->studentDisplaySecondary() }} · {{ $run->assessmentVenue() }} · {{ $run->practiceSite?->name }}</p>
        @if(!$fieldScore && $run->assessmentVenue() === 'PBF')
            <p class="mt-2 text-sm font-semibold text-cyan-800">Nilai total manual · Bobot rubrik pembimbing PBF menunggu konfirmasi.</p>
        @endif
        <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">Penilai</dt><dd class="font-bold">{{ $score->assessor->name_snapshot }}</dd></div>
            <div><dt class="text-slate-500">Penginput</dt><dd class="font-bold">
                @if(data_get($score->source_summary, 'method') === 'preceptor_link')
                    Preseptor melalui tautan pribadi
                @elseif(data_get($score->source_summary, 'recorded_by_core_user_id'))
                    Koordinator / Core {{ data_get($score->source_summary, 'recorded_by_core_user_id') }}
                @else
                    {{ $locked ? 'Tidak tercatat' : auth()->user()->name.' (Koordinator/Admin)' }}
                @endif
            </dd></div>
        </dl>
        @unless($inWorkbench ?? false)
            <p class="mt-3 text-sm text-slate-600">Nilai preseptor dan pembimbing disimpan terpisah. Penggabungan menunggu ketentuan resmi.</p>
        @endunless
        @if(data_get($score->source_summary, 'recorded_at'))
            <p class="mt-2 text-xs text-slate-500">Pencatatan terakhir: {{ data_get($score->source_summary, 'recorded_at') }} · Core penginput {{ data_get($score->source_summary, 'recorded_by_core_user_id') }}</p>
        @endif
    </header>
    @if($fieldScore && $hardcopy)
        <section class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white p-4">
            <div><h2 class="font-bold">Total dari Lembar Fisik</h2><p class="text-sm text-slate-600">{{ data_get($score->source_summary, 'basis') }}</p></div>
            <a href="{{ route('management.pkpa-preceptor.evidence', $score) }}" class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold text-cyan-800">Unduh Bukti PDF</a>
        </section>
    @endif
    @if($fieldScore && $ready && ! $locked && $score->assessor->status !== 'replaced')
        <details data-hardcopy-section class="rounded-lg border border-slate-200 bg-white p-4" @if($errors->has('evidence')) open @endif>
            <summary class="cursor-pointer font-bold">Catat Total dari Lembar Fisik</summary>
            <form data-hardcopy-form method="POST" enctype="multipart/form-data" action="{{ route('management.pkpa-preceptor.record-total', $score) }}" class="mt-3 grid gap-3 sm:grid-cols-2" onsubmit="return confirm('Simpan nilai total dan kunci penilaian ini?')">
                @csrf
                <input type="hidden" name="score_version" value="{{ $score->row_version }}">
                <label class="text-sm font-semibold">Total (maks. {{ (float) $score->component->maximum_raw_score }})
                    <input type="number" name="raw_score" min="0" max="{{ $score->component->maximum_raw_score }}" step="0.01" required class="si-input">
                </label>
                <label class="min-w-0 text-sm font-semibold">Bukti scan PDF
                    <input type="file" name="evidence" accept="application/pdf,.pdf" required class="si-input">
                </label>
                <label class="text-sm font-semibold sm:col-span-2">Dasar pencatatan
                    <input name="recording_basis" maxlength="1500" required class="si-input">
                </label>
                <button class="min-h-11 justify-self-start rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">{{ ($inWorkbench ?? false) ? 'Kunci Total & Lanjut' : 'Simpan & Kunci Total' }}</button>
            </form>
        </details>
    @endif
    @if($fieldScore && $score->status === 'submitted' && ! $score->assessment->locked_at && ! $score->assessment->gradeResult)
        <details class="rounded-lg border border-slate-200 bg-white p-4">
            <summary class="cursor-pointer font-semibold text-amber-900">Buka Koreksi</summary>
            <form method="POST" action="{{ route('management.pkpa-preceptor.reopen', $score) }}" class="mt-2 flex flex-wrap items-end gap-2">
                @csrf
                <label class="min-w-0 flex-1 text-sm font-semibold">Alasan koreksi<input name="reason" maxlength="1500" required class="si-input"></label>
                <button class="min-h-11 rounded-md border border-amber-400 px-3 text-sm font-semibold text-amber-900">Buka Nilai</button>
            </form>
        </details>
    @endif
    <div data-workbench-rubric>
    @if($usesGuide)
        @include('shared.pkpa-apotek-assessment-form', ['assignment' => $score->assessor, 'routePrefix' => 'management', 'attendanceSummary' => $attendanceSummary])
    @else
        <form method="POST" action="{{ route('management.pkpa-assessments.scores.save', ['score' => $score] + $backFilters) }}" class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5">
            @csrf
            <input type="hidden" name="score_version" value="{{ $score->row_version }}">
            @if(!$ready)<p class="text-sm text-amber-800">Menunggu status siap dinilai.</p>@endif
            <label class="grid gap-2 text-sm font-bold">Nilai {{ $label }} (maks. {{ $score->component->maximum_raw_score }})<input name="raw_score" type="number" min="0" max="{{ $score->component->maximum_raw_score }}" step="0.01" required value="{{ old('raw_score', $score->raw_score) }}" class="w-full rounded-lg border-slate-200" @disabled($locked || !$ready)></label>
            <label class="grid gap-2 text-sm font-bold">Catatan penilai<textarea name="overall_comments" rows="3" class="w-full rounded-lg border-slate-200" @disabled($locked || !$ready)>{{ old('overall_comments', $score->comments) }}</textarea></label>
            <label class="grid gap-2 text-sm font-bold">Dasar pencatatan oleh koordinator<textarea name="recording_basis" rows="2" maxlength="1500" required class="w-full rounded-lg border-slate-200" @disabled($locked || !$ready)>{{ old('recording_basis', data_get($score->source_summary, 'basis')) }}</textarea></label>
            @unless($locked)
                <div class="flex flex-wrap gap-2"><button class="rounded-lg border border-slate-300 px-4 py-3 text-sm font-bold" @disabled(!$ready)>Simpan Draf</button><button formaction="{{ route('management.pkpa-assessments.scores.submit', ['score' => $score] + $backFilters) }}" class="rounded-lg bg-cyan-700 px-4 py-3 text-sm font-bold text-white" @disabled(!$ready)>{{ ($inWorkbench ?? false) ? 'Kirim & Lanjut' : 'Kirim & Kunci' }}</button></div>
            @endunless
        </form>
    @endif
    </div>
</div>
