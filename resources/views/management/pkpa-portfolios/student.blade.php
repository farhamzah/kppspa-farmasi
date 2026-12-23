@extends('layouts.app')

@section('title', 'Portofolio Mahasiswa')
@section('page_title', 'Portofolio Mahasiswa')

@section('content')
<div class="space-y-4">
    <a href="{{ route('management.pkpa-portfolios.index', ['program_id' => $enrollment->pkpa_program_id, ...request()->only(['q', 'wahana', 'penempatan', 'upload', 'page', 'view'])]) }}" class="inline-flex py-2 text-sm font-bold text-cyan-800 hover:underline">Kembali ke Rekap Unggahan</a>
    <section class="rounded-lg border border-slate-200 bg-white p-4 sm:p-6">
        <h2 class="break-words text-xl font-bold">{{ $enrollment->student_name_snapshot ?: 'Nama belum tersedia' }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ $enrollment->student_number }}</p>
        @if($errors->any())<p role="alert" class="mt-3 text-sm text-rose-800">{{ $errors->first() }}</p>@endif
        <div class="mt-4 divide-y divide-slate-200 border-t border-slate-200">
            @foreach($wahana + ['other' => 'Wahana lainnya'] as $code => $label)
                @foreach($portfolios->get($code, []) as $portfolio)
                    <article class="scroll-mt-24 py-4" @if($loop->first) id="portofolio-{{ $code }}" @endif>
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div><h3 class="font-bold">{{ $label }}@if($placementLabels[$portfolio->id]) · {{ $placementLabels[$portfolio->id] }}@endif</h3><p class="text-sm text-slate-600">{{ $portfolio->rotationRun?->practiceSite?->name ?: data_get($portfolio->placement_snapshot, 'practice_site', '-') }}</p></div>
                            <p class="text-sm text-slate-600">{{ $portfolio->statusLabel() }} · {{ count(data_get($portfolio->progress_snapshot, 'blocking', [])) }} catatan</p>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach(['docx', 'pdf'] as $format)
                                <form method="POST" action="{{ route('management.pkpa-portfolios.exports.store', [$portfolio, $format]) }}">@csrf<button class="min-h-10 rounded-lg border border-slate-300 px-3 text-sm font-semibold">Unduh {{ strtoupper($format) }} Sistem</button></form>
                            @endforeach
                            @if($portfolio->status === 'approved')
                                <form method="POST" action="{{ route('management.pkpa-portfolios.publish', $portfolio) }}">@csrf<button class="min-h-10 rounded-lg bg-cyan-700 px-3 text-sm font-bold text-white">Terbitkan</button></form>
                            @endif
                        </div>
                        @php($latestScan = $availableScans[$portfolio->id])
                        @if($latestScan)
                            <div class="mt-4">
                                <p class="text-sm font-semibold">Scan Bertanda Tangan · Versi {{ $latestScan->version_number }}</p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <a href="{{ route('pkpa-signed-documents.show', $latestScan) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center rounded-lg bg-cyan-700 px-3 text-sm font-bold text-white">Pratinjau PDF</a>
                                    <a href="{{ route('pkpa-signed-documents.show', ['document' => $latestScan, 'download' => 1]) }}" class="inline-flex min-h-11 items-center rounded-lg border border-cyan-700 px-3 text-sm font-bold text-cyan-800">Unduh PDF</a>
                                </div>
                            </div>
                        @elseif($portfolio->signedDocuments->isNotEmpty())
                            <p class="mt-3 text-sm text-amber-800">File scan terbaru tidak tersedia.</p>
                        @endif
                        @if($portfolio->signedDocuments->isNotEmpty())
                            <details class="mt-3 text-sm">
                                <summary class="cursor-pointer font-semibold text-cyan-800">Riwayat scan ({{ $portfolio->signedDocuments->count() }})</summary>
                                <ul class="mt-2 divide-y divide-slate-200">
                                    @foreach($portfolio->signedDocuments->sortByDesc('version_number') as $document)
                                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2">
                                            <span>Versi {{ $document->version_number }} · {{ $document->created_at?->format('d/m/Y H:i') }}</span>
                                            <a href="{{ route('pkpa-signed-documents.show', $document) }}" target="_blank" rel="noopener" class="font-semibold text-cyan-800 underline">Pratinjau</a>
                                            <a href="{{ route('pkpa-signed-documents.show', ['document' => $document, 'download' => 1]) }}" class="font-semibold text-cyan-800 underline">Unduh Scan</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            <p class="mt-3 text-sm text-slate-600">Belum ada scan bertanda tangan.</p>
                        @endif
                        @if(! in_array($portfolio->status, ['draft', 'in_progress', 'field_revision_requested', 'internal_revision_requested', 'published', 'superseded', 'cancelled'], true))
                            <details class="mt-3 text-sm">
                                <summary class="cursor-pointer font-semibold text-amber-800">Buka Ulang Portofolio</summary>
                                <form method="POST" action="{{ route('management.pkpa-portfolios.reopen', $portfolio) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                    @csrf
                                    <label class="min-w-0 flex-1 font-semibold">Alasan<input name="reason" required maxlength="1000" class="si-input"></label>
                                    <button class="min-h-10 rounded-lg border border-amber-400 px-3 font-semibold text-amber-800">Buka Ulang</button>
                                </form>
                            </details>
                        @endif
                    </article>
                @endforeach
            @endforeach
            @if($portfolios->isEmpty())<p class="py-4 text-sm text-slate-600">Belum ada portofolio untuk mahasiswa ini.</p>@endif
        </div>
    </section>
</div>
@endsection
