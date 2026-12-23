<nav aria-label="Alur evaluasi PKPA" class="flex flex-wrap gap-x-5 border-b border-slate-200 bg-white px-4 sm:px-6">
    @foreach([
        ['Nilai Wahana', 'management.pkpa-assessments.index', ['management.pkpa-assessments.*', 'management.pkpa-preceptor.*']],
        ['Sidang Komprehensif', 'management.pkpa-compre.sessions.index', ['management.pkpa-compre.*']],
        ['Rekap Nilai', 'management.pkpa-evaluation.index', ['management.pkpa-evaluation.*']],
        ['Penyelesaian PKPA', 'management.pkpa-final-program.index', ['management.pkpa-final-program.*']],
    ] as [$label, $routeName, $patterns])
        @php($current = request()->routeIs(...$patterns))
        <a href="{{ route($routeName, request()->only('program_id')) }}" @if($current) aria-current="page" @endif
           class="inline-flex min-h-11 items-center gap-2 border-b-2 text-sm font-semibold {{ $current ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">
            <span class="text-xs tabular-nums">{{ $loop->iteration }}.</span>{{ $label }}
        </a>
    @endforeach
</nav>
