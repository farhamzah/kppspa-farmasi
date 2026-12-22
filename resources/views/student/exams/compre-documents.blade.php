<section id="berkas-sidang" class="scroll-mt-4 rounded-lg bg-white p-4 sm:p-6" aria-labelledby="compre-documents-heading">
    <h2 id="compre-documents-heading" class="text-xl font-bold">Berkas Sidang Komprehensif</h2>
    @foreach($compreRuns as $programRuns)
        @php($byVenue = $programRuns->keyBy(fn ($run) => $run->compreVenueCode()))
        <h3 class="mt-3 text-sm font-semibold text-slate-600">{{ $programRuns->first()->program->name }}</h3>
        <div class="mt-2 divide-y divide-slate-200">
            @foreach(\App\Support\PkpaComprePolicy::DOMAINS as $code => $venue)
                @php($run = $byVenue->get($code))
                <section class="py-4">
                    <h4 class="text-base font-bold">{{ $venue }}</h4>
                    @if($run)
                        <div class="mt-3 grid gap-4 md:grid-cols-2">
                            <div class="min-w-0">
                                <label class="text-sm font-semibold" for="ia-{{ $run->id }}">IA {{ $venue }} (PDF, maks. 10 MB)</label>
                                @if($run->compreIa)
                                    <a class="mt-1 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('student.pkpa-exams.ia.download', $run->compreIa) }}">{{ $run->compreIa->original_filename }}</a>
                                @else
                                    <p class="mt-1 text-sm text-slate-600">Belum diunggah</p>
                                @endif
                                <form method="POST" action="{{ route('student.pkpa-exams.ia.store', $run) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="file" required name="ia_file" id="ia-{{ $run->id }}" accept="application/pdf,.pdf" class="block max-w-full text-sm file:mr-2 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:font-semibold">
                                    <button class="rounded-md bg-cyan-700 px-3 py-2 text-sm font-semibold text-white">{{ $run->compreIa ? 'Unggah Ulang IA' : 'Unggah IA' }}</button>
                                </form>
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold">Laporan Portofolio {{ $venue }}</p>
                                @if($version = $run->rotationReport?->currentVersion)
                                    <a class="mt-1 block break-all text-sm font-semibold text-cyan-800 underline" href="{{ route('student.pkpa-rotation-reports.versions.download', $version) }}">{{ $version->original_filename }}</a>
                                @else
                                    <p class="mt-1 text-sm text-slate-600">Belum diunggah</p>
                                @endif
                                <a class="mt-2 inline-flex rounded-md border border-cyan-700 px-3 py-2 text-sm font-semibold text-cyan-800" href="{{ route('student.pkpa-academics.show', ['run' => $run, 'asal' => 'sidang']) }}#laporan-rotasi">{{ $version ? 'Buka Laporan Portofolio' : 'Siapkan Laporan Portofolio' }}</a>
                            </div>
                        </div>
                    @else
                        <p class="mt-1 text-sm text-slate-600">Rotasi belum tersedia.</p>
                    @endif
                </section>
            @endforeach
        </div>
    @endforeach
</section>
