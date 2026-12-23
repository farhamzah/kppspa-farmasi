@extends('layouts.app')

@section('title', 'Pemantauan Portofolio')
@section('page_title', 'Pemantauan Portofolio')

@section('content')
<section class="min-w-0 rounded-lg border border-slate-200 bg-white">
    <nav aria-label="Portofolio" class="flex flex-wrap gap-4 border-b border-slate-200 px-4 sm:px-6">
        @foreach(['report' => 'Per Mahasiswa', 'wahana' => 'Per Wahana', 'templates' => 'Template Portofolio'] as $tab => $label)
            <a href="{{ route('management.pkpa-portfolios.index', array_replace($filters, ['program_id' => $program?->id, 'view' => $tab === 'report' ? null : $tab])) }}"
               @if($view === $tab) aria-current="page" @endif
               class="border-b-2 py-3 text-sm font-bold {{ $view === $tab ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">{{ $label }}</a>
        @endforeach
    </nav>

    @if($view === 'templates')
        <div class="divide-y divide-slate-200 px-4 sm:px-6">
            @forelse($templates as $template)
                <article class="flex flex-wrap items-start justify-between gap-2 py-4 text-sm">
                    <div><h2 class="font-bold">{{ $template->name }}</h2><p class="text-slate-600">{{ $template->code }} · v{{ $template->version_number }} · {{ $template->practiceDomain?->name ?? 'Semua wahana' }}</p></div>
                    <p class="text-slate-600">{{ $template->sections_count }} bagian · {{ $template->status === 'active' ? 'Aktif' : $template->status }}</p>
                </article>
            @empty
                <p class="py-5 text-sm text-slate-600">Belum ada template portofolio.</p>
            @endforelse
        </div>
    @else
        <form method="GET" action="{{ route('management.pkpa-portfolios.index') }}" class="grid items-end gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 sm:px-6 xl:grid-cols-[1.25fr_1fr_0.8fr_0.9fr_auto]">
            @if($view === 'wahana')<input type="hidden" name="view" value="wahana">@endif
            @if(filled($filters['penempatan'] ?? null))<input type="hidden" name="penempatan" value="{{ $filters['penempatan'] }}">@endif
            <div class="min-w-0 text-sm">
                <label for="upload-program" class="font-semibold">Program PKPA</label>
                <select id="upload-program" name="program_id" class="si-input min-h-11">
                    @foreach($programs as $item)
                        <option value="{{ $item->id }}" @selected($item->id === $program?->id)>{{ $item->code }}</option>
                    @endforeach
                </select>
            </div>
            <label class="min-w-0 text-sm font-semibold">Mahasiswa
                <input type="search" name="q" maxlength="120" value="{{ $filters['q'] ?? '' }}" placeholder="Nama atau NIM" class="si-input min-h-11">
            </label>
            <div class="min-w-0 text-sm">
                <label for="upload-wahana" class="font-semibold">Wahana</label>
                <select id="upload-wahana" name="wahana" class="si-input min-h-11">
                    @unless($view === 'wahana')<option value="">Semua wahana</option>@endunless
                    @foreach($wahana as $code => $label)
                        <option value="{{ $code }}" @selected(($filters['wahana'] ?? '') === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0 text-sm">
                <label for="upload-status" class="font-semibold">Status unggahan</label>
                <select id="upload-status" name="upload" class="si-input min-h-11 disabled:opacity-60">
                    <option value="">Semua status</option>
                    <option value="uploaded" @selected(($filters['upload'] ?? '') === 'uploaded')>Sudah unggah</option>
                    <option value="missing" @selected(($filters['upload'] ?? '') === 'missing')>Belum unggah</option>
                </select>
            </div>
            <div class="flex flex-wrap gap-2">
                <button class="min-h-11 rounded-lg bg-cyan-700 px-4 text-sm font-bold text-white hover:bg-cyan-800">Terapkan</button>
                <a href="{{ route('management.pkpa-portfolios.index', ['program_id' => $program?->id, 'view' => $filters['view'] ?? null]) }}" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-sm font-semibold text-slate-700">Reset</a>
            </div>
        </form>
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
            <div>
                @if($view === 'wahana')
                    <h2 class="text-lg font-bold">Unggahan {{ $wahana[$filters['wahana']] }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $totals[$filters['wahana']] }} dari {{ $rows->total() }} mahasiswa pada hasil filter sudah unggah.</p>
                @else
                    <h2 class="text-lg font-bold">PDF Portofolio Bertanda Tangan</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $rows->total() }} mahasiswa · Centang: PDF tersedia. Kosong: belum ada PDF. Bukan status persetujuan.</p>
                @endif
            </div>
            @if($program)
                @php($reportFilters = array_replace($filters, ['program_id' => $program->id]))
                <div class="flex flex-wrap gap-2" aria-label="Keluaran rekap">
                    @foreach([
                        ['upload-report.preview', 'Pratinjau', []],
                        ['upload-report.preview', 'Cetak A4', ['print' => 1]],
                        ['upload-report.pdf', 'Unduh PDF', []],
                        ['upload-report', 'Unduh Excel', []],
                    ] as [$route, $label, $options])
                        <a href="{{ route('management.pkpa-portfolios.'.$route, $reportFilters + $options) }}"
                           class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-3 text-sm font-bold text-cyan-800 hover:bg-cyan-50">{{ $label }}</a>
                    @endforeach
                </div>
            @endif
        </div>
        @if($view === 'wahana')
            @if($filters['wahana'] === 'PEM')
                <nav aria-label="Penempatan Pemerintahan" class="flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-200 px-4 sm:px-6">
                    @foreach(['' => 'Semua Penempatan'] + $governmentPlacements as $code => $label)
                        @php($selected = ($filters['penempatan'] ?? '') === $code)
                        <a href="{{ route('management.pkpa-portfolios.index', array_replace($filters, ['program_id' => $program?->id, 'penempatan' => $code ?: null])) }}"
                           @if($selected) aria-current="page" @endif
                           class="inline-flex min-h-11 items-center border-b-2 text-sm font-semibold {{ $selected ? 'border-cyan-700 text-cyan-800' : 'border-transparent text-slate-600 hover:text-cyan-800' }}">{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
            @include('management.pkpa-portfolios.by-wahana')
        @else
        <div class="relative isolate max-h-[min(68dvh,40rem)] max-w-full overflow-auto overscroll-x-contain border-y border-slate-200" tabindex="0" role="region" aria-label="Matriks unggahan per mahasiswa dan wahana">
            <table class="pkpa-upload-matrix w-full min-w-[52rem] table-fixed border-separate border-spacing-0 text-sm">
                <colgroup>
                    <col class="w-[9rem] sm:w-[13rem]">
                    @foreach($wahana as $code => $label)
                        <col @class(['w-[11rem]' => $code === 'PEM'])>
                    @endforeach
                </colgroup>
                <thead class="sticky top-0 z-20 bg-slate-100">
                    <tr class="bg-slate-100">
                        <th scope="col" class="sticky left-0 z-10 border-b border-r border-slate-200 bg-slate-100 px-3 py-3 text-left sm:px-5">Mahasiswa / NIM</th>
                        @foreach($wahana as $code => $label)
                            @php($venueFilter = ($filters['wahana'] ?? null) === $code ? $filters : array_diff_key($filters, ['upload' => true, 'penempatan' => true]))
                            <th scope="col" class="border-b border-slate-200 px-2 py-3 text-center align-top whitespace-normal {{ ($filters['wahana'] ?? '') === $code ? 'bg-cyan-50 text-cyan-900' : '' }}">
                                <a href="{{ route('management.pkpa-portfolios.index', array_replace($venueFilter, ['program_id' => $program?->id, 'view' => 'wahana', 'wahana' => $code])) }}"
                                   class="font-bold text-cyan-800 hover:underline focus-visible:underline">{{ $label }}</a>
                                <span class="mt-1 block whitespace-nowrap text-xs font-normal normal-case tracking-normal text-slate-600 tabular-nums" title="{{ $totals[$code] }} dari {{ $rows->total() }} mahasiswa sudah unggah">{{ $totals[$code] }} dari {{ $rows->total() }}<span class="sr-only"> sudah unggah</span></span>
                                @if($code === 'PEM')
                                    <span class="mt-0.5 block text-xs font-medium normal-case tracking-normal text-slate-600">{{ $governmentPlacements[$filters['penempatan'] ?? ''] ?? 'Puskesmas, Dinkes, Loka BPOM' }}</span>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php($studentUrl = route('management.pkpa-portfolios.student', ['enrollment' => $row['student'], ...$filters, 'page' => $rows->currentPage()]))
                        <tr class="group">
                            <th scope="row" class="sticky left-0 z-10 border-b border-r border-slate-200 bg-white px-3 py-2 text-left whitespace-normal group-hover:bg-slate-50 sm:px-5">
                                <a class="block min-h-10 break-words font-bold text-cyan-800 hover:underline" href="{{ $studentUrl }}">
                                    {{ $row['student']->student_name_snapshot ?: 'Nama belum tersedia' }}
                                    <span class="block break-all text-xs font-normal text-slate-600">{{ $row['student']->student_number }}</span>
                                </a>
                            </th>
                            @foreach($wahana as $code => $label)
                                @php($documents = $row['documents'][$code] ?? [])
                                <td class="border-b border-slate-200 p-1 text-center {{ ($filters['wahana'] ?? '') === $code ? 'bg-cyan-50/60' : 'group-hover:bg-slate-50' }}">
                                    @if(count($documents) > 1)
                                        <a href="{{ $studentUrl }}#portofolio-{{ $code }}" class="inline-flex min-h-11 items-center px-2 font-semibold text-cyan-800 hover:underline" aria-label="Lihat {{ count($documents) }} PDF {{ $label }}">{{ count($documents) }} PDF</a>
                                    @elseif($documents)
                                        @php($document = reset($documents))
                                        @php($documentLabel = $governmentPlacements[array_key_first($documents)] ?? $label)
                                        <a href="{{ route('pkpa-signed-documents.show', $document) }}" target="_blank" rel="noopener"
                                           title="Buka PDF {{ $documentLabel }} · v{{ $document->version_number }}"
                                           aria-label="Buka PDF {{ $documentLabel }} (tab baru)"
                                           class="inline-flex size-11 items-center justify-center rounded-lg text-emerald-800 hover:bg-emerald-50">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>
                                        </a>
                                    @else
                                        <span class="sr-only">Belum ada PDF {{ $label }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ count($wahana) + 1 }}" class="px-4 py-5 text-sm text-slate-600">Tidak ada mahasiswa sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endif
        @if($rows->hasPages())<div class="px-4 py-3 sm:px-6">{{ $rows->links() }}</div>@endif
    @endif
</section>
@if($view !== 'templates')
    <script>
        const uploadWahana = document.getElementById('upload-wahana');
        const uploadStatus = document.getElementById('upload-status');
        function syncUploadStatus() {
            uploadStatus.disabled = !uploadWahana.value;
            if (uploadStatus.disabled) uploadStatus.value = '';
        }
        uploadWahana.addEventListener('change', syncUploadStatus);
        syncUploadStatus();
    </script>
@endif
@endsection
