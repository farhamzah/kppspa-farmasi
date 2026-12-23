<section class="rounded-lg border border-slate-200 bg-white px-4 pt-4 sm:px-6">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
            <h2 class="font-bold text-slate-900">Ujian &amp; Nilai Alur Lama</h2>
            <p class="mt-1 text-sm text-slate-600">Data ini terpisah dari sidang komprehensif dan nilai wahana PKPA.</p>
        </div>
        <a class="text-sm font-semibold text-cyan-800 hover:underline" href="{{ route('management.pkpa-compre.sessions.index') }}">Buka Jadwal Komprehensif</a>
    </div>
    <nav aria-label="Ujian dan nilai alur lama" class="mt-2 flex flex-wrap gap-x-5">
        @foreach([
            ['Pengajuan', 'management.exam-requests.index', ['management.exam-requests.*']],
            ['Jadwal', 'management.pkpa-exams.index', ['management.pkpa-exams.*', 'management.exams.*']],
            ['Nilai', 'management.pkpa-score-monitoring.index', ['management.pkpa-score-monitoring.*', 'management.scores.*']],
        ] as [$label, $routeName, $patterns])
            @php($current = request()->routeIs(...$patterns))
            <a href="{{ route($routeName) }}" @if($current) aria-current="page" @endif
               class="inline-flex min-h-11 items-center border-b-2 text-sm font-semibold {{ $current ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">{{ $label }}</a>
        @endforeach
    </nav>
</section>
