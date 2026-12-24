@extends('layouts.app')
@section('title', 'Pemantauan Mahasiswa')
@section('page_title', $selectedLogbook ? 'Validasi Logbook' : 'Pemantauan Mahasiswa')
@section('content')
@php
    $statusLabel = [
        'submitted' => config('my_pkpa.preceptor_document_validation_enabled') ? 'Menunggu Preseptor' : 'Siap Divalidasi',
        'field_approved' => 'Siap Validasi Akhir',
        'approved' => 'Siap Validasi Akhir',
        'internal_approved' => 'Tervalidasi Final',
        'revision_requested' => 'Perlu Revisi',
        'rejected' => 'Ditolak',
    ];
    $statusClass = [
        'submitted' => 'bg-amber-50 text-amber-700',
        'field_approved' => 'bg-cyan-50 text-cyan-700',
        'approved' => 'bg-cyan-50 text-cyan-700',
        'internal_approved' => 'bg-emerald-50 text-emerald-700',
        'revision_requested' => 'bg-orange-50 text-orange-700',
        'rejected' => 'bg-rose-50 text-rose-700',
    ];
    $canValidate = $selectedLogbook && in_array($selectedLogbook->status, \App\Models\PkpaLogbookEntry::internalReviewStatuses(), true);
    $internalReview = $selectedLogbook?->reviews
        ?->where('reviewer_type', 'internal')
        ->sortByDesc('reviewed_at')
        ->first();
@endphp

<div class="space-y-5">
    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700">{{ $errors->first() }}</div>
    @endif

    @if($selectedLogbook)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'view' => 'ready']) }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-200 bg-white px-4 text-sm font-bold text-slate-700">Kembali ke Antrean Validasi</a>
            <p class="text-sm text-slate-500">{{ $run->studentDisplayName() }} · {{ $run->practiceSite?->name }}</p>
        </div>

        <section class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 {{ $canValidate ? 'ring-cyan-200' : 'ring-slate-200' }}">
            <header class="border-b border-slate-100 px-5 py-5 sm:px-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-xs font-black uppercase tracking-widest text-cyan-700">{{ $run->practiceDomain?->name }} · {{ $selectedLogbook->entry_date?->translatedFormat('d M Y') }}</p>
                        <h2 class="mt-2 text-2xl font-black text-slate-950">{{ $selectedLogbook->title }}</h2>
                    </div>
                    <span class="w-fit shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $statusClass[$selectedLogbook->status] ?? 'bg-slate-100 text-slate-700' }}">{{ $statusLabel[$selectedLogbook->status] ?? str($selectedLogbook->status)->replace('_', ' ')->headline() }}</span>
                </div>
            </header>

            <div class="grid gap-0 xl:grid-cols-[minmax(0,1fr)_23rem]">
                <div class="space-y-5 p-5 sm:p-6">
                    <section>
                        <h3 class="text-xs font-black uppercase tracking-wide text-slate-500">Uraian Aktivitas</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-7 text-slate-800">{{ $selectedLogbook->activity_summary }}</p>
                    </section>
                    <section class="border-t border-slate-100 pt-5">
                        <h3 class="text-xs font-black uppercase tracking-wide text-slate-500">Kompetensi yang Dicapai</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-7 text-slate-800">{{ $selectedLogbook->learning_outcomes }}</p>
                    </section>
                    <section class="border-t border-slate-100 pt-5">
                        <h3 class="text-xs font-black uppercase tracking-wide text-slate-500">Refleksi Mahasiswa</h3>
                        <p class="mt-2 whitespace-pre-line text-sm leading-7 text-slate-800">{{ $selectedLogbook->reflection }}</p>
                    </section>
                    <section class="border-t border-slate-100 pt-5">
                        <h3 class="text-xs font-black uppercase tracking-wide text-slate-500">Bukti Kegiatan</h3>
                        <div class="mt-3 space-y-2">
                            @forelse($selectedLogbook->attachments as $attachment)
                                <a href="{{ $attachment->isExternalLink() ? $attachment->previewUrl() : route('internal-supervisor.pkpa-logbooks.attachments.download', $attachment) }}" target="_blank" class="flex min-h-11 items-center justify-between gap-3 rounded-lg border border-slate-200 px-4 py-3 text-sm font-bold text-slate-700 hover:border-cyan-300 hover:text-cyan-800">
                                    <span>{{ $attachment->displayLabel() }}</span>
                                    <span>{{ $attachment->isExternalLink() ? 'Preview Bukti' : 'Unduh Bukti' }}</span>
                                </a>
                            @empty
                                <p class="text-sm text-slate-500">Tidak ada bukti terlampir.</p>
                            @endforelse
                        </div>
                    </section>
                </div>

                <aside class="border-t border-slate-100 bg-slate-50 p-5 xl:border-l xl:border-t-0 sm:p-6">
                    <div class="xl:sticky xl:top-28">
                        <div class="mb-4 border-b border-slate-200 pb-4 text-sm">
                        <strong>Presensi: {{ $day->attendanceLabel() }}</strong>
                        @if($day->attendance)
                            <p>{{ \App\Support\PkpaDailyActivity::TYPES[$day->attendance->attendance_type] ?? '' }} {{ $day->attendance->check_in_time }} {{ $day->attendance->check_out_time }}</p>
                            <p>{{ $day->attendance->student_notes }}</p>
                        @endif
                        @if($canValidate && $day->attendanceReady())
                            <form method="POST" action="{{ route('internal-supervisor.pkpa-operations.approve-days') }}">
                                @csrf
                                <input type="hidden" name="ids[]" value="{{ $day->selection() }}">
                                <button class="mt-3 rounded-lg bg-cyan-700 px-4 py-3 font-bold text-white">Setujui presensi &amp; logbook</button>
                            </form>
                        @endif
                    </div>
                    @if($canValidate)
                            <p class="text-xs font-black uppercase tracking-widest text-cyan-700">Keputusan Pembimbing Dalam</p>
                            <h3 class="mt-2 text-xl font-black text-slate-950">Keputusan logbook</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">Catatan wajib untuk revisi atau penolakan.</p>
                            <form method="POST" action="{{ route('internal-supervisor.pkpa-logbooks.monitoring', $selectedLogbook) }}" class="mt-5 space-y-3">
                                @csrf
                                <label class="grid gap-2">
                                    <span class="text-sm font-bold text-slate-700">Catatan</span>
                                    <textarea name="comments" rows="5" class="w-full rounded-xl border-slate-200 text-sm" placeholder="Tulis catatan yang spesifik bila perlu"></textarea>
                                </label>
                                <button name="action" value="approved" class="flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-600 px-4 py-3 text-sm font-bold text-white">Setujui logbook saja</button>
                                <div class="grid grid-cols-2 gap-2">
                                    <button name="action" value="revision_requested" class="min-h-11 rounded-xl border border-amber-300 bg-white px-3 py-2 text-sm font-bold text-amber-700">Minta Revisi</button>
                                    <button name="action" value="rejected" class="min-h-11 rounded-xl border border-rose-300 bg-white px-3 py-2 text-sm font-bold text-rose-700">Tolak</button>
                                </div>
                            </form>
                        @elseif($selectedLogbook->status === 'internal_approved')
                            <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                                <p class="text-xs font-black uppercase tracking-widest text-emerald-700">Validasi Selesai</p>
                                <h3 class="mt-2 text-lg font-black text-emerald-950">Logbook sudah dikunci</h3>
                                <p class="mt-2 text-sm leading-6 text-emerald-800">Keputusan final sudah tersimpan. Formulir validasi dinonaktifkan agar keputusan tidak terisi dua kali.</p>
                            </div>
                            <dl class="mt-5 space-y-4 text-sm">
                                <div><dt class="font-bold text-slate-500">Waktu validasi</dt><dd class="mt-1 font-semibold text-slate-900">{{ $selectedLogbook->internal_reviewed_at?->translatedFormat('d M Y, H:i') ?? $internalReview?->reviewed_at?->translatedFormat('d M Y, H:i') ?? '-' }}</dd></div>
                                <div><dt class="font-bold text-slate-500">Keputusan</dt><dd class="mt-1 font-semibold text-emerald-700">Tervalidasi Final</dd></div>
                                <div><dt class="font-bold text-slate-500">Catatan</dt><dd class="mt-1 whitespace-pre-line leading-6 text-slate-800">{{ filled($internalReview?->comments) ? $internalReview->comments : 'Tidak ada catatan tambahan.' }}</dd></div>
                            </dl>
                            @if($nextReadyLogbook)
                                <a href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'view' => 'ready', 'logbook' => $nextReadyLogbook]) }}" class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-cyan-700 px-4 py-2 text-center text-sm font-bold text-white">Validasi Logbook Berikutnya</a>
                            @else
                                <a href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'view' => 'ready']) }}" class="mt-6 inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-center text-sm font-bold text-slate-700">Kembali ke Antrean Validasi</a>
                            @endif
                        @else
                            <p class="text-xs font-black uppercase tracking-widest text-slate-500">Status Logbook</p>
                            <h3 class="mt-2 text-lg font-black text-slate-950">Belum dapat divalidasi</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-600">{{ $selectedLogbook->status === 'submitted' ? 'Logbook masih menunggu keputusan Preseptor.' : 'Logbook ini tidak memerlukan validasi akhir pada status saat ini.' }}</p>
                            <a href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'view' => 'ready']) }}" class="mt-5 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-cyan-700 px-4 py-2 text-sm font-bold text-white">Buka yang Siap Divalidasi</a>
                        @endif
                    </div>
                </aside>
            </div>
        </section>
    @endif
</div>
@endsection
