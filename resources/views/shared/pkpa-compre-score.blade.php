@php($locked = $score->status === 'submitted')
<a href="{{ $backUrl }}" class="text-sm font-semibold text-cyan-700">Kembali ke Mahasiswa Ujian</a>
<header class="mt-5 border-b border-slate-200 pb-5">
    <div class="flex flex-wrap items-start justify-between gap-4"><div class="min-w-0"><h1 class="break-words text-2xl font-bold">{{ $score->student_name_snapshot }}</h1><p class="mt-1 text-sm text-slate-500">{{ $score->student_number_snapshot }} / {{ $examLabel }}</p></div><span class="rounded-full px-3 py-1 text-sm font-semibold {{ $locked ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' }}">{{ $locked ? 'Final terkunci' : ($score->status === 'correction' ? 'Dalam koreksi' : 'Draf') }}</span></div>
    <p class="mt-3 text-sm text-slate-600">Penilai: {{ $assessorName }} @if($assignmentLabel) / {{ $assignmentLabel }} @endif</p>
    <p class="mt-1 text-sm text-slate-600">{{ $schedule }}</p>
    @if($locked)<p class="mt-3 text-sm font-semibold text-emerald-800">Dikirim {{ $score->submitted_at?->format('d/m/Y H:i') }} WIB. Koreksi memerlukan pembukaan kembali oleh koordinator.</p>@endif
</header>
@if($portfolioPdfs->isNotEmpty())
    <section class="flex flex-wrap items-center gap-3 border-b border-slate-200 py-4" aria-label="PDF portofolio mahasiswa">
        <h2 class="mr-1 text-sm font-bold text-slate-800">PDF portofolio</h2>
        @foreach($portfolioPdfs as $code => $pdf)
            <a href="{{ route($portfolioRoute, ['score' => $score, 'document' => $pdf]) }}" target="_blank" rel="noopener noreferrer"
               class="inline-flex min-h-11 items-center gap-2 rounded-md border border-cyan-200 bg-cyan-50 px-3 text-sm font-semibold text-cyan-900 hover:bg-cyan-100">
                {{ (\App\Support\PkpaComprePolicy::DOMAINS + \App\Support\PkpaComprePolicy::SECOND_DOMAINS)[$code] }}
                <span class="text-xs font-normal">v{{ $pdf->version_number }}</span>
                <span aria-hidden="true">&nearr;</span><span class="sr-only">Buka PDF di tab baru</span>
            </a>
        @endforeach
    </section>
@endif
@if($correctionReason)<div role="status" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900"><strong>Catatan koordinator:</strong> {{ $correctionReason }}</div>@endif
<form method="POST" action="{{ $saveUrl }}" id="score-form" class="pb-6">
    @csrf
    <input type="hidden" name="version" value="{{ $score->version }}">
    <fieldset @disabled($locked) class="min-w-0 divide-y divide-slate-200">
        @foreach($score->rubric_snapshot['criteria'] as $criterion)
            <section class="py-5" data-criterion data-weight="{{ $criterion['weight'] }}">
                <div class="flex items-start justify-between gap-3"><h2 class="font-bold">{{ $loop->iteration }}. {{ $criterion['label'] }}</h2><span class="shrink-0 text-sm font-semibold text-slate-500">{{ $criterion['weight'] }}%</span></div>
                @if($locked)
                    <p class="mt-2 text-sm"><strong class="text-emerald-800">{{ $score->scores[$criterion['code']] }} / 5</strong> / {{ $criterion['levels'][$score->scores[$criterion['code']]] }}</p>
                @else
                <div class="mt-3 grid grid-cols-5 gap-2" role="group" aria-label="{{ $criterion['label'] }}">
                    @foreach([1 => 'Sangat Kurang', 2 => 'Kurang', 3 => 'Cukup', 4 => 'Baik', 5 => 'Sangat Baik'] as $value => $label)
                        <label class="flex min-h-20 cursor-pointer flex-col items-center gap-1 rounded-lg border border-slate-200 px-1 py-2 text-center text-xs has-[:checked]:border-cyan-600 has-[:checked]:bg-cyan-50 has-[:checked]:text-cyan-900"><input type="radio" name="scores[{{ $criterion['code'] }}]" value="{{ $value }}" @checked((string) old('scores.'.$criterion['code'], $score->scores[$criterion['code']] ?? '') === (string) $value) class="h-4 w-4 accent-cyan-700"><span class="text-base font-bold">{{ $value }}</span><span class="break-words">{{ $label }}</span></label>
                    @endforeach
                </div>
                <details class="mt-3 text-sm text-slate-600"><summary class="cursor-pointer font-semibold">Indikator rubrik</summary><ol class="mt-2 list-inside list-decimal space-y-1">@foreach($criterion['levels'] as $description)<li>{{ $description }}</li>@endforeach</ol></details>
                @endif
            </section>
        @endforeach
        <section class="space-y-4 py-5">
            @if($locked)
                <div><h2 class="text-sm font-bold">Kelebihan mahasiswa</h2><p class="mt-2 whitespace-pre-line text-sm">{{ $score->strengths ?: '-' }}</p></div>
                <div><h2 class="text-sm font-bold">Hal yang perlu ditingkatkan</h2><p class="mt-2 whitespace-pre-line text-sm">{{ $score->improvements ?: '-' }}</p></div>
                <div><h2 class="text-sm font-bold">Keputusan penguji</h2><p class="mt-2 text-sm">{{ \App\Support\PkpaCompreRubric::DECISIONS[$score->decision] }}</p></div>
            @else
            <label class="block text-sm font-semibold">Kelebihan mahasiswa<textarea name="strengths" rows="3" maxlength="5000" class="mt-2 block w-full rounded-lg border border-slate-300 p-3">{{ old('strengths', $score->strengths) }}</textarea></label>
            <label class="block text-sm font-semibold">Hal yang perlu ditingkatkan<textarea name="improvements" rows="3" maxlength="5000" class="mt-2 block w-full rounded-lg border border-slate-300 p-3">{{ old('improvements', $score->improvements) }}</textarea></label>
            <label class="block text-sm font-semibold">Keputusan penguji<select name="decision" class="mt-2 block min-h-11 w-full rounded-lg border border-slate-300 p-3"><option value="">Pilih keputusan</option>@foreach(\App\Support\PkpaCompreRubric::DECISIONS as $value => $label)<option value="{{ $value }}" @selected(old('decision', $score->decision) === $value)>{{ $label }}</option>@endforeach</select></label>
            @endif
        </section>
    </fieldset>
    <div class="{{ $locked ? '' : 'sticky bottom-0' }} border-t border-slate-200 bg-white py-4">
        <div class="flex flex-wrap items-center justify-between gap-4"><div><span class="text-sm text-slate-500">Nilai penguji</span><div class="text-2xl font-bold"><span id="score-total">{{ $score->total ?? '-' }}</span><span class="ml-1 text-sm font-normal text-slate-500">/ 100</span></div></div>
            @unless($locked)<div class="flex flex-wrap gap-2"><button name="action" value="draft" class="min-h-11 rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold">Simpan Draf</button><button name="action" value="submit" class="min-h-11 rounded-lg bg-cyan-700 px-4 py-2 text-sm font-bold text-white">Kirim Nilai Final</button></div>@endunless
        </div>
        @unless($locked)<label class="mt-3 flex items-start gap-2 text-sm"><input type="checkbox" name="confirm" value="1" class="mt-1 h-4 w-4 shrink-0"><span>Saya mengonfirmasi nilai final ini benar dan diberikan atas nama {{ $assessorName }}.</span></label>@endunless
    </div>
</form>
@unless($locked)
<script>
const form = document.getElementById('score-form');
function updateTotal() {
    let total = 0, complete = true;
    document.querySelectorAll('[data-criterion]').forEach(row => {
        const selected = row.querySelector('input:checked');
        if (!selected) { complete = false; return; }
        total += Number(selected.value) / 5 * Number(row.dataset.weight);
    });
    document.getElementById('score-total').textContent = complete ? total.toFixed(2) : '-';
}
form.addEventListener('change', updateTotal);
form.addEventListener('submit', function (event) {
    if (event.submitter?.value === 'submit' && !confirm('Kirim nilai final? Setelah dikirim, perubahan harus dibuka oleh koordinator.')) event.preventDefault();
});
updateTotal();
</script>
@endunless
