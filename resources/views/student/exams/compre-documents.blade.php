<section id="berkas-sidang" class="scroll-mt-4 rounded-lg bg-white p-4 sm:p-6" aria-labelledby="compre-documents-heading">
    <h2 id="compre-documents-heading" class="text-xl font-bold">Laporan Portofolio per Wahana</h2>
    @foreach($stageDocuments as $stage => [$stageRuns, $stageReports])
        @foreach($stageRuns as $enrollmentId => $programRuns)
            @php
                $byVenue = $programRuns->keyBy(fn ($run) => $run->compreVenueCode());
                $reports = $stageReports->get($enrollmentId);
                $domains = \App\Support\PkpaComprePolicy::domains($stage);
            @endphp
            <h3 class="mt-3 text-sm font-semibold text-slate-600">
                Tahap {{ $stage }} · {{ $programRuns->first()->program->name }}@if($reports !== null) · {{ count($reports) }}/{{ count($domains) }} laporan @endif
            </h3>
            <div class="mt-2 divide-y divide-slate-200">
                @foreach($domains as $code => $venue)
                    @php
                        $run = $byVenue->get($code);
                        $document = $reports !== null ? ($reports[$code] ?? null) : $run?->rotationReport?->currentVersion;
                        $signed = $document instanceof \App\Models\PkpaPortfolioSignedDocument;
                    @endphp
                    <section class="flex flex-col items-start gap-2 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                        <div class="min-w-0">
                            <h4 class="text-base font-bold">{{ $venue }}</h4>
                            @if($signed)
                                <a class="mt-1 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('pkpa-signed-documents.show', $document) }}">PDF bertanda tangan: {{ $document->download_filename }}</a>
                            @elseif($document)
                                <a class="mt-1 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('student.pkpa-rotation-reports.versions.download', $document) }}">{{ $document->original_filename }}</a>
                            @else
                                <p class="mt-1 text-sm text-slate-600">{{ $run ? 'Belum diunggah' : 'Rotasi belum tersedia' }}</p>
                            @endif
                        </div>
                        @if($run && $reports !== null && ! $document && \App\Models\PkpaRotationPortfolio::usesUploadReview())
                            <a class="inline-flex shrink-0 rounded-md border border-cyan-700 px-3 py-2 text-sm font-semibold text-cyan-800" href="{{ route('student.pkpa-portfolios.index', ['run' => $run->id]) }}">Unggah Portofolio</a>
                        @elseif($run && ! $signed)
                            <a class="inline-flex shrink-0 rounded-md border border-cyan-700 px-3 py-2 text-sm font-semibold text-cyan-800" href="{{ route('student.pkpa-academics.show', ['run' => $run, 'asal' => 'sidang']) }}#laporan-rotasi">{{ $document ? 'Buka Laporan Portofolio' : 'Siapkan Laporan Portofolio' }}</a>
                        @endif
                    </section>
                @endforeach
            </div>
            @if($stage === 'II')
                @php($iaDocument = $iaDocuments->get($enrollmentId))
                <section class="border-t border-slate-200 py-4">
                    <h4 class="text-base font-bold">IA Sidang II</h4>
                    @if($iaDocument && $iaDocument->available())
                        <a class="mt-1 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('pkpa-compre.ia.show', $iaDocument) }}">{{ $iaDocument->download_filename }}</a>
                    @else
                        <p class="mt-1 text-sm text-amber-800">Belum diunggah</p>
                    @endif
                    @include('student.exams.ia-upload', ['iaEnrollmentId' => $enrollmentId])
                </section>
            @endif
        @endforeach
    @endforeach
</section>
