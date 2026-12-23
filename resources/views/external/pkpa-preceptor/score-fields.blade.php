<h2 data-score-student class="mt-2 break-words text-xl font-bold">{{ $run->studentDisplayName() }}</h2>
<p class="mt-1 text-sm text-slate-600">{{ $run->enrollment?->student_number }} · {{ $run->practiceSite?->name }}</p>
@include('shared.pkpa-apotek-assessment-form', ['assignment' => $score->assessor, 'routePrefix' => 'external-preceptor'])
