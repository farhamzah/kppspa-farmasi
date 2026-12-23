@extends('layouts.app')

@section('title', 'Nilai Wahana')
@section('page_title', 'Nilai Wahana')

@section('content')
@php
    $assessmentGroups = $assessments?->getCollection()->groupBy(fn ($assessment) => $assessment->rotationRun->assessmentVenue());
    $runGroups = $runs?->getCollection()->groupBy(fn ($run) => $run->assessmentVenue());
    $canRelease = session('active_role') === 'koordinator_kp' && config('my_pkpa.grade_release_enabled');
    $scoreLabels = [
        'not_started' => 'Belum diisi', 'draft' => 'Draf', 'submitted' => 'Terkirim',
        'approved' => 'Disetujui', 'locked' => 'Terkunci', 'revision_requested' => 'Perlu revisi',
    ];
@endphp
<div class="space-y-4">
    <x-pkpa.evaluation-nav />
    <section class="min-w-0 rounded-lg border border-slate-200 bg-white">
        <nav aria-label="Nilai Wahana" class="flex flex-wrap gap-x-5 border-b border-slate-200 px-4 sm:px-6">
            @foreach(['schemes' => 'Skema & Bobot', 'prepare' => 'Siapkan Penilaian', 'grades' => 'Daftar Nilai'] as $key => $label)
                <a href="{{ route('management.pkpa-assessments.index', array_replace($filters, ['tab' => $key === 'grades' ? null : $key, 'q' => $key === 'schemes' ? null : ($filters['q'] ?? null)])) }}" @if($key === $tab) aria-current="page" @endif
                   class="inline-flex min-h-11 items-center border-b-2 text-sm font-semibold {{ $key === $tab ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('management.pkpa-preceptor.index', ['program_id' => $filters['program_id'] ?? null]) }}" class="inline-flex min-h-11 items-center border-b-2 border-transparent text-sm font-semibold text-cyan-800 hover:underline">Rekap &amp; Tautan Preseptor</a>
        </nav>
        <form method="GET" action="{{ route('management.pkpa-assessments.index') }}" class="grid items-end gap-3 px-4 py-4 sm:grid-cols-2 sm:px-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.4fr)_auto]">
            @if($tab !== 'grades')<input type="hidden" name="tab" value="{{ $tab }}">@endif
            <label class="min-w-0 text-sm font-semibold">Program
                <select name="program_id" class="si-input"><option value="">Semua program</option>@foreach($programs as $program)<option value="{{ $program->id }}" @selected($program->id == ($filters['program_id'] ?? null))>{{ $program->code }}</option>@endforeach</select>
            </label>
            <label class="min-w-0 text-sm font-semibold">Wahana
                <select name="domain_id" class="si-input"><option value="">Semua wahana</option>@foreach($domains as $domain)<option value="{{ $domain->id }}" @selected($domain->id == ($filters['domain_id'] ?? null))>{{ $domain->name }}</option>@endforeach</select>
            </label>
            @unless($tab === 'schemes')
                <label class="min-w-0 text-sm font-semibold">Mahasiswa
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="120" placeholder="Nama atau NIM" class="si-input">
                </label>
            @endunless
            <div class="flex flex-wrap gap-2">
                <button class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Terapkan</button>
                <a href="{{ route('management.pkpa-assessments.index', ['tab' => $tab === 'grades' ? null : $tab]) }}" class="inline-flex min-h-11 items-center rounded-md border border-slate-300 px-3 text-sm font-semibold">Reset</a>
            </div>
        </form>
    </section>
    @if ($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-800">{{ $errors->first() }}</div>
    @endif

    @if($tab === 'schemes')
    <details class="rounded-lg border border-slate-200 bg-white p-4 sm:px-6" @if($errors->any()) open @endif>
            <summary class="cursor-pointer font-bold">Buat Skema per Wahana</summary>
            <div class="mt-4 space-y-4">
                @foreach ($programDomains as $domain)
                    <div class="rounded-2xl border border-slate-100 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-black text-slate-900">{{ $domain->practiceDomain?->name }}</p>
                                <p class="text-xs text-slate-500">{{ $domain->program?->name }} · Saat ini: {{ $domain->activeAssessmentScheme?->code ?? 'Belum ada' }}</p>
                            </div>
                            @if ($domain->activeAssessmentScheme)
                                <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">Aktif</span>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('management.pkpa-assessment-schemes.store', $domain) }}" class="mt-4 grid gap-3">
                            @csrf
                            <div class="grid gap-3 sm:grid-cols-2">
                                <input name="code" placeholder="Kode skema" class="rounded-2xl border-slate-200 text-sm" required>
                                <input name="name" placeholder="Nama skema" class="rounded-2xl border-slate-200 text-sm" required>
                                <input name="maximum_score" type="number" step="0.01" value="100" class="rounded-2xl border-slate-200 text-sm">
                                <select name="rounding_mode" class="rounded-2xl border-slate-200 text-sm">
                                    <option value="half_up">Half up</option>
                                    <option value="half_even">Half even</option>
                                    <option value="floor">Floor</option>
                                    <option value="ceil">Ceil</option>
                                </select>
                            </div>
                            <button class="rounded-2xl bg-slate-900 px-4 py-2 text-sm font-bold text-white">Buat Skema</button>
                        </form>
                    </div>
                @endforeach
            </div>
    </details>

        <section class="rounded-lg border border-slate-200 bg-white p-4 sm:px-6">
            <h2 class="text-lg font-bold">Skema dan Komponen Nilai</h2>
            <div class="mt-4 space-y-4">
                @forelse ($schemes as $scheme)
                    @php $weight = $scheme->components->where('status', 'active')->sum(fn ($c) => (float) $c->weight_percentage); @endphp
                    <div class="rounded-2xl border border-slate-100 p-4">
                        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                            <div>
                                <p class="font-black text-slate-900">{{ $scheme->code }} v{{ $scheme->version_number }} · {{ $scheme->name }}</p>
                                <p class="text-xs text-slate-500">{{ $scheme->programDomain?->practiceDomain?->name }} · Bobot aktif {{ number_format($weight, 2) }}%</p>
                            </div>
                            @if(! $scheme->is_current || $scheme->status !== 'active')
                            <form method="POST" action="{{ route('management.pkpa-assessment-schemes.activate', $scheme) }}" onsubmit="return confirm('Gunakan skema ini untuk formulir penilaian berikutnya?')">
                                @csrf
                                <button class="rounded-lg bg-cyan-700 px-3 py-2 text-xs font-bold text-white">{{ $scheme->status === 'draft' ? 'Aktifkan' : 'Aktifkan Kembali' }}</button>
                            </form>
                            @else
                                <span class="text-xs font-semibold text-slate-600">{{ $scheme->status === 'active' ? 'Aktif' : 'Tidak aktif' }}</span>
                            @endif
                        </div>
                        @if ($scheme->status === 'draft')
                            <form method="POST" action="{{ route('management.pkpa-assessment-components.store', $scheme) }}" class="mt-4 grid gap-3 lg:grid-cols-7">
                                @csrf
                                <input name="code" placeholder="Kode" class="rounded-xl border-slate-200 text-xs" required>
                                <input name="name" placeholder="Komponen" class="rounded-xl border-slate-200 text-xs lg:col-span-2" required>
                                <select name="component_type" class="rounded-xl border-slate-200 text-xs"><option value="field_supervisor_assessment">Preseptor</option><option value="internal_supervisor_assessment">Pembimbing Dalam</option><option value="special_task">Tugas</option><option value="rotation_report">Laporan</option><option value="custom">Custom</option></select>
                                <select name="assessor_type" class="rounded-xl border-slate-200 text-xs"><option value="field_supervisor">Preseptor</option><option value="internal_supervisor">Pembimbing Dalam</option><option value="multiple">Preseptor + Pembimbing Dalam</option><option value="coordinator">Koordinator</option><option value="system">Sistem</option></select>
                                <input name="weight_percentage" type="number" step="0.0001" placeholder="Bobot" class="rounded-xl border-slate-200 text-xs" required>
                                <input type="hidden" name="calculation_method" value="direct_score">
                                <input type="hidden" name="maximum_raw_score" value="100">
                                <button class="rounded-xl bg-slate-900 px-3 py-2 text-xs font-bold text-white">Tambah</button>
                            </form>
                        @endif
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($scheme->components as $component)
                                <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700">{{ $component->code }} {{ $component->weight_percentage }}%</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada skema penilaian.</p>
                @endforelse
            </div>
            @if($schemes->hasPages())<div class="mt-4">{{ $schemes->links() }}</div>@endif
        </section>
    @elseif($tab === 'grades')
    @if($pendingVenues->isNotEmpty())
        <aside class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
            <h2 class="font-bold">Formulir belum disiapkan</h2>
            @foreach($pendingVenues as $label => $missing)
                <div class="flex flex-wrap items-center justify-between gap-2 py-1">
                    <span>{{ $label }} · {{ $missing->count() }} rotasi</span>
                    <a class="inline-flex min-h-10 items-center font-bold text-cyan-900 underline" href="{{ route('management.pkpa-assessments.index', array_replace($filters, ['tab' => 'prepare', 'program_id' => $missing->first()->pkpa_program_id, 'domain_id' => $missing->first()->practice_domain_id])) }}">Periksa &amp; siapkan</a>
                </div>
            @endforeach
        </aside>
    @endif
    <section class="min-w-0 rounded-lg border border-slate-200 bg-white">
        <header class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4 sm:px-6">
            <h2 class="text-lg font-bold">Nilai Preseptor dan Pembimbing</h2>
            <a href="{{ route('management.pkpa-assessments.export') }}" class="inline-flex min-h-10 items-center rounded-md border border-slate-300 px-3 text-sm font-semibold text-cyan-800">Ekspor Semua Nilai Wahana</a>
        </header>
        <dl class="mt-3 grid grid-cols-3 gap-2 border-y border-slate-200 bg-slate-50 px-4 py-3 sm:px-6">
            @foreach($summary as $label => $value)
                <div><dt class="text-xs font-semibold text-slate-600">{{ $label }}</dt><dd class="text-lg font-bold tabular-nums">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="space-y-6 p-4 sm:px-6">
            @forelse ($assessmentGroups as $venue => $domainAssessments)
            <x-pkpa.domain-group :name="$venue" :code="null" :count="$domainAssessments->count()">
            <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="text-left text-xs uppercase text-slate-500">
                    <tr><th class="px-3 py-2">Mahasiswa</th><th class="px-3 py-2">Tempat</th><th class="px-3 py-2">Preseptor</th><th class="px-3 py-2">Pembimbing Dalam</th><th class="px-3 py-2">Status</th><th class="px-3 py-2">Nilai Wahana</th><th class="px-3 py-2">Tindakan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($domainAssessments as $assessment)
                        @php
                            $activeScores = $assessment->componentScores->reject(fn ($score) => $score->assessor?->status === 'replaced');
                            $fieldScore = $activeScores->first(fn ($score) => $score->assessor?->assessor_type === 'field_supervisor');
                            $internalScore = $activeScores->first(fn ($score) => $score->assessor?->assessor_type === 'internal_supervisor');
                            $separate = $assessment->scheme?->usesSeparateAssessorResults();
                            $periodBlock = $assessment->rotationRun->assessmentBlockReason();
                            $alert = $assessment->rotationRun->academicAlert();
                            $state = match (true) {
                                $assessment->gradeResult?->result_status === 'released' => 'Dirilis',
                                $assessment->gradeResult?->result_status === 'finalized' => 'Difinalisasi',
                                $periodBlock !== null => $periodBlock,
                                $assessment->completion_status === 'complete' => $separate ? 'Lengkap / nilai terpisah' : 'Siap finalisasi',
                                default => 'Belum lengkap',
                            };
                        @endphp
                        <tr>
                            <td class="px-3 py-3">
                                <div class="font-bold text-slate-900">{{ $assessment->rotationRun?->studentDisplayName() ?? '-' }}</div>
                                <div class="text-xs text-slate-500">{{ $assessment->rotationRun?->studentDisplaySecondary() ?? '-' }}</div>
                            </td>
                            <td class="px-3 py-3">{{ $assessment->rotationRun?->practiceSite?->name }}</td>
                            <td class="px-3 py-3"><span class="font-bold text-slate-900">{{ $fieldScore?->raw_score ?? '-' }}</span><div class="text-xs text-slate-600">{{ $scoreLabels[$fieldScore?->status] ?? 'Belum diisi' }}</div></td>
                            <td class="px-3 py-3"><span class="font-bold text-slate-900">{{ $internalScore?->raw_score ?? '-' }}</span><div class="text-xs text-slate-600">{{ $scoreLabels[$internalScore?->status] ?? 'Belum diisi' }}</div></td>
                            <td class="px-3 py-3">
                                {{ $state }}
                                @if($alert && !$periodBlock)
                                    <details class="mt-1 text-xs text-amber-900">
                                        <summary class="cursor-pointer font-semibold">Catatan akademik</summary>
                                        {{ $alert }} Tidak menghalangi penilaian.
                                    </details>
                                @endif
                            </td>
                            <td class="px-3 py-3">{{ $assessment->gradeResult?->final_score ?? '-' }}</td>
                            <td class="px-3 py-3">
                                <div class="flex flex-wrap gap-2">
                                    @foreach($activeScores->filter(fn ($score) => in_array($score->assessor?->assessor_type, ['field_supervisor', 'internal_supervisor'])) as $manualScore)
                                        <a href="{{ route('management.pkpa-assessments.scores.show', ['score' => $manualScore, 'page' => $assessments->currentPage()] + array_intersect_key($filters, array_flip(['program_id', 'domain_id', 'q']))) }}" class="rounded-lg border border-cyan-200 p-2 text-xs font-bold text-cyan-800">{{ $periodBlock || in_array($manualScore->status, ['submitted', 'approved', 'locked']) ? 'Lihat' : 'Isi' }} {{ $manualScore->assessor->assessor_type === 'field_supervisor' ? 'Nilai Preseptor' : 'Nilai Pembimbing' }}</a>
                                    @endforeach
                                    @if(! $separate && ! $assessment->gradeResult && $assessment->completion_status === 'complete' && session('active_role') === 'koordinator_kp')
                                        <form method="POST" action="{{ route('management.pkpa-rotation-assessments.finalize', $assessment) }}">@csrf<button class="rounded-xl bg-slate-900 px-3 py-2 text-xs font-bold text-white">Finalisasi</button></form>
                                    @endif
                                    @if ($assessment->gradeResult?->result_status === 'finalized' && $canRelease)
                                        <form method="POST" action="{{ route('management.pkpa-grade-results.release', $assessment->gradeResult) }}" onsubmit="return confirm('Rilis nilai wahana ini ke mahasiswa?')">@csrf<button class="rounded-lg bg-cyan-700 px-3 py-2 text-xs font-bold text-white">Rilis ke Mahasiswa</button></form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            </x-pkpa.domain-group>
            @empty
                <p class="text-sm text-slate-600">Tidak ada penilaian wahana yang cocok.</p>
                <a class="inline-flex text-sm font-semibold text-cyan-800 hover:underline" href="{{ route('management.pkpa-assessments.index', array_replace($filters, ['tab' => 'prepare'])) }}">Buka Siapkan Penilaian</a>
            @endforelse
        </div>
        @if($assessments->hasPages())<div class="border-t border-slate-200 px-4 py-3 sm:px-6">{{ $assessments->links() }}</div>@endif
    </section>

    @else
    <details open class="rounded-lg border border-slate-200 bg-white p-4 sm:px-6">
        <summary class="cursor-pointer font-bold">Siapkan Penilaian Sekaligus</summary>
        <ul class="mt-3 divide-y divide-slate-200">
            @forelse($programDomains->filter(fn ($domain) => $domain->activeAssessmentScheme) as $domain)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                    <span>{{ $domain->practiceDomain?->name }} · {{ $domain->program?->code }}</span>
                    <form method="POST" action="{{ route('management.pkpa-rotation-assessments.prepare', $domain) }}" onsubmit="return confirm('Siapkan formulir penilaian untuk semua mahasiswa di wahana ini?')">
                        @csrf
                        <button class="min-h-10 rounded-md border border-cyan-700 px-3 font-semibold text-cyan-800">Siapkan Formulir</button>
                    </form>
                </li>
            @empty
                <li class="text-sm text-slate-600">Belum ada skema penilaian aktif untuk pilihan ini.</li>
            @endforelse
        </ul>
    </details>
    <section class="min-w-0 rounded-lg border border-slate-200 bg-white p-4 sm:px-6">
        <h2 class="text-lg font-bold">Rotasi Tanpa Formulir Nilai</h2>
        <div class="mt-4 space-y-8">
            @forelse ($runGroups as $venue => $domainRuns)
            <x-pkpa.domain-group :name="$venue" :code="null" :count="$domainRuns->count()">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($domainRuns as $run)
                <div class="rounded-2xl border border-slate-100 p-4">
                    <p class="font-black text-slate-900">{{ $run->studentDisplayName() }}</p>
                    <p class="text-xs text-slate-500">{{ $run->studentDisplaySecondary() }}</p>
                    <p class="text-sm text-slate-500">{{ $run->practiceSite?->name }}</p>
                    <p class="mt-1 text-xs text-slate-600">{{ $run->assessmentBlockReason() ?? 'Periode selesai. Siap dinilai setelah formulir dibuat.' }}</p>
                    @if($run->requirement?->programDomain?->activeAssessmentScheme)
                    <form method="POST" action="{{ route('management.pkpa-rotation-assessments.store', $run) }}" class="mt-3">
                        @csrf
                        <button class="rounded-xl bg-cyan-700 px-3 py-2 text-xs font-bold text-white">Buat Penilaian</button>
                    </form>
                    @else
                        <p class="mt-2 text-xs font-semibold text-amber-800">Skema belum aktif</p>
                    @endif
                </div>
            @endforeach
            </div>
            </x-pkpa.domain-group>
            @empty
                <p class="text-sm text-slate-500">Tidak ada rotasi tanpa formulir nilai untuk pilihan ini.</p>
            @endforelse
        </div>
        @if($runs->hasPages())<div class="mt-4">{{ $runs->links() }}</div>@endif
    </section>
    @endif
</div>
@endsection
