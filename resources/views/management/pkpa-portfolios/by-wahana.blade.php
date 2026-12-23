<div class="divide-y divide-slate-200 border-t border-slate-200">
    @forelse($rows as $row)
        @php($documents = $row['documents'][$filters['wahana']] ?? [])
        <article class="grid min-h-16 gap-2 px-4 py-3 sm:grid-cols-[minmax(0,1fr)_10rem_minmax(13rem,1fr)] sm:items-center sm:px-6">
            <div class="min-w-0">
                <a href="{{ route('management.pkpa-portfolios.student', ['enrollment' => $row['student'], ...$filters, 'page' => $rows->currentPage()]) }}" class="break-words text-sm font-bold text-cyan-800 hover:underline">{{ $row['student']->student_name_snapshot ?: 'Nama belum tersedia' }}</a>
                <p class="break-all text-xs text-slate-600">{{ $row['student']->student_number }}</p>
            </div>
            <p class="text-sm font-semibold {{ $documents ? 'text-emerald-800' : 'text-slate-600' }}">
                {{ $documents ? 'Sudah unggah' : 'Belum unggah' }}
                @if($documents)<span class="block text-xs font-normal text-slate-600">{{ count($documents) }} PDF</span>@endif
            </p>
            <div class="space-y-2">
                @foreach($documents as $placement => $document)
                    <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                        <span class="text-xs text-slate-600">{{ $governmentPlacements[$placement] ?? $wahana[$filters['wahana']] }} · v{{ $document->version_number }}</span>
                        <a href="{{ route('pkpa-signed-documents.show', $document) }}" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-2 text-sm font-semibold text-cyan-800">Pratinjau</a>
                        <a href="{{ route('pkpa-signed-documents.show', ['document' => $document, 'download' => 1]) }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-2 text-sm font-semibold text-cyan-800">Unduh PDF</a>
                    </div>
                @endforeach
            </div>
        </article>
    @empty
        <p class="px-4 py-5 text-sm text-slate-600 sm:px-6">Tidak ada mahasiswa sesuai filter.</p>
    @endforelse
</div>
