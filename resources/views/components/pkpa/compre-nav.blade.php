@props(['programId' => null])
<nav aria-label="Sidang Komprehensif" class="flex flex-wrap gap-x-4 gap-y-2">
    @foreach([
        ['Jadwal & Rekap', 'management.pkpa-compre.sessions.index', ['management.pkpa-compre.sessions.*']],
        ['Penguji Eksternal', 'management.pkpa-compre.index', ['management.pkpa-compre.index', 'management.pkpa-compre.show']],
        ['Surat Undangan Eksternal', 'management.pkpa-compre.invitation-drafts.index', ['management.pkpa-compre.invitation-drafts.*']],
    ] as [$label, $routeName, $patterns])
        @php($current = request()->routeIs(...$patterns) && !($routeName === 'management.pkpa-compre.invitation-drafts.index' && request('recipient_type') === 'internal'))
        <a href="{{ route($routeName, ['program_id' => $programId ?: null]) }}" @if($current) aria-current="page" @endif
           class="inline-flex min-h-10 items-center rounded-md border px-3 text-sm font-semibold {{ $current ? 'border-cyan-200 bg-cyan-50 text-cyan-900' : 'border-slate-200 bg-white text-slate-700 hover:text-cyan-800' }}">{{ $label }}</a>
    @endforeach
    @php($internalCurrent = request()->routeIs('management.pkpa-compre.invitation-drafts.*') && request('recipient_type') === 'internal')
    <a href="{{ route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $programId ?: null, 'recipient_type' => 'internal']) }}" @if($internalCurrent) aria-current="page" @endif class="inline-flex min-h-10 items-center rounded-md border px-3 text-sm font-semibold {{ $internalCurrent ? 'border-cyan-200 bg-cyan-50 text-cyan-900' : 'border-slate-200 bg-white text-slate-700' }}">Surat Undangan Internal</a>
</nav>
