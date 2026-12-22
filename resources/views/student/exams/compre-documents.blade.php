<section id="berkas-sidang" class="scroll-mt-4 rounded-lg bg-white p-4 sm:p-6" aria-labelledby="compre-documents-heading">
    <h2 id="compre-documents-heading" class="text-xl font-bold">Laporan Portofolio per Wahana</h2>
    @foreach($compreRuns as $programRuns)
        @php($byVenue = $programRuns->keyBy(fn ($run) => $run->compreVenueCode()))
        <h3 class="mt-3 text-sm font-semibold text-slate-600">{{ $programRuns->first()->program->name }}</h3>
        <div class="mt-2 divide-y divide-slate-200">
            @foreach(\App\Support\PkpaComprePolicy::DOMAINS as $code => $venue)
                @php($run = $byVenue->get($code))
                @php($version = $run?->rotationReport?->currentVersion)
                <section class="flex flex-col items-start gap-2 py-4 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                    <div class="min-w-0">
                        <h4 class="text-base font-bold">{{ $venue }}</h4>
                        @if($version)
                            <a class="mt-1 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('student.pkpa-rotation-reports.versions.download', $version) }}">{{ $version->original_filename }}</a>
                        @else
                            <p class="mt-1 text-sm text-slate-600">{{ $run ? 'Belum diunggah' : 'Rotasi belum tersedia' }}</p>
                        @endif
                    </div>
                    @if($run)
                        <a class="inline-flex shrink-0 rounded-md border border-cyan-700 px-3 py-2 text-sm font-semibold text-cyan-800" href="{{ route('student.pkpa-academics.show', ['run' => $run, 'asal' => 'sidang']) }}#laporan-rotasi">{{ $version ? 'Buka Laporan Portofolio' : 'Siapkan Laporan Portofolio' }}</a>
                    @endif
                </section>
            @endforeach
        </div>
    @endforeach
</section>
