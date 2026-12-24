@extends('layouts.app')
@section('title', 'Presensi & Logbook')
@section('page_title', 'Presensi & Logbook')
@section('content')
@php
    $attendanceStatuses = [
        'draft' => 'Draf',
        'submitted' => 'Menunggu Pembimbing Dalam',
        'approved' => 'Disetujui',
        'revision_requested' => 'Perlu Revisi',
        'rejected' => 'Ditolak',
    ];
    $logbookStatuses = [
        'draft' => 'Draf',
        'submitted' => config('my_pkpa.preceptor_document_validation_enabled') ? 'Menunggu Validasi Preseptor' : 'Menunggu Pembimbing Dalam',
        'field_approved' => 'Tervalidasi Preseptor',
        'internal_approved' => 'Tervalidasi Pembimbing Dalam',
        'revision_requested' => 'Perlu Revisi',
        'rejected' => 'Ditolak',
    ];
    $attendanceDraftCount = $run->attendanceRecords->whereIn('submission_status', ['draft', 'revision_requested'])->count();
    $logbookFinalCount = $run->logbookEntries->where('status', 'internal_approved')->count();
    $assignmentSupervisors = $run->currentAssignment?->supervisors ?? collect();
    $fieldSupervisor = $run->activeSupervisor('field')
        ?? $run->supervisorHistories->firstWhere('supervisor_type', 'field')
        ?? $assignmentSupervisors->firstWhere('supervisor_type', 'field');
    $internalSupervisor = $run->activeSupervisor('internal')
        ?? $run->supervisorHistories->firstWhere('supervisor_type', 'internal')
        ?? $assignmentSupervisors->firstWhere('supervisor_type', 'internal');
    $identityRows = [
        'Nama Mahasiswa' => $run->studentDisplayName(),
        'NIM' => $run->enrollment?->student_number ?: '-',
        'Universitas' => 'Universitas Buana Perjuangan Karawang',
        'Wahana PKPA' => $run->practiceDomain?->name ?: '-',
        'Periode PKPA' => trim(collect([
            optional($run->scheduled_start_date)->format('d M Y'),
            optional($run->scheduled_end_date)->format('d M Y'),
        ])->filter()->implode(' - ')) ?: '-',
        'Preseptor' => $fieldSupervisor?->name_snapshot ?: '-',
        'Pembimbing Dalam' => $internalSupervisor?->name_snapshot ?: '-',
    ];
    $editableLogbookStatuses = ['draft', 'revision_requested'];
    $editableAttendanceStatuses = ['draft', 'revision_requested'];
    $days = \App\Support\PkpaDailyActivity::forRun($run, true);
    $revisionLogbooks = $run->logbookEntries->where('status', 'revision_requested');
    $revisionAttendance = $run->attendanceRecords->where('submission_status', 'revision_requested');
@endphp
<div class="space-y-5">
    @if(session('status'))<div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700">{{ $errors->first() }}</div>@endif
    @if($revisionLogbooks->isNotEmpty() || $revisionAttendance->isNotEmpty())
        <section id="catatan-revisi" class="scroll-mt-6 border-l-4 border-amber-500 bg-amber-50 p-5" aria-labelledby="revision-heading">
            <h2 id="revision-heading" class="text-lg font-black text-amber-950">Catatan Revisi Pembimbing</h2>
            <p class="mt-1 text-sm text-amber-900">{{ $revisionLogbooks->count() }} logbook dan {{ $revisionAttendance->count() }} presensi perlu diperbaiki.</p>
            <ul class="mt-3 divide-y divide-amber-200">
                @foreach($revisionLogbooks as $revisionEntry)
                    @php($latestRevision = $revisionEntry->reviews->sortByDesc('id')->firstWhere('action', 'revision_requested'))
                    <li class="py-3">
                        <a href="#logbook-{{ $revisionEntry->id }}" class="font-bold text-cyan-800 underline">Logbook {{ $revisionEntry->entry_date?->format('d M Y') }}: {{ $revisionEntry->title }}</a>
                        <p class="mt-1 text-xs text-amber-900">{{ $latestRevision?->reviewer_type === 'field' ? 'Preseptor' : 'Pembimbing Dalam' }}{{ $latestRevision?->reviewer ? ' · '.$latestRevision->reviewer->name : '' }}{{ $latestRevision?->reviewed_at ? ' · '.$latestRevision->reviewed_at->format('d M Y H:i') : '' }}</p>
                        <p class="mt-2 whitespace-pre-wrap break-words text-sm text-amber-950">{{ $latestRevision?->comments ?: 'Catatan revisi belum tersedia. Hubungi pembimbing untuk rincian perbaikan.' }}</p>
                    </li>
                @endforeach
                @foreach($revisionAttendance as $revisionRecord)
                    <li class="py-3">
                        <a href="#presensi-{{ $revisionRecord->id }}" class="font-bold text-cyan-800 underline">Presensi {{ $revisionRecord->attendance_date?->format('d M Y') }}</a>
                        <p class="mt-2 whitespace-pre-wrap break-words text-sm text-amber-950">{{ $revisionRecord->field_supervisor_notes ?: 'Hubungi pembimbing untuk rincian perbaikan presensi.' }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-sky-100">
        <p class="text-xs font-black uppercase tracking-widest text-cyan-700">{{ $run->practiceDomain?->name }}</p>
        <h2 class="mt-1 text-2xl font-black text-slate-950">{{ $run->practiceSite?->name }}</h2>
        <p class="mt-2 text-sm text-slate-500">{{ $run->scheduled_start_date?->format('d M Y') }} - {{ $run->scheduled_end_date?->format('d M Y') }} / status {{ str($run->status)->replace('_', ' ')->headline() }}</p>
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl bg-slate-50 px-4 py-3">
                <p class="text-xs font-black uppercase tracking-widest text-slate-500">Kemajuan</p>
                <p class="mt-1 font-black text-slate-950">{{ optional($run->progressSnapshots->first())->progress_percentage ?? 0 }}%</p>
            </div>
            <div class="rounded-xl bg-amber-50 px-4 py-3 ring-1 ring-amber-100">
                <p class="text-xs font-black uppercase tracking-widest text-amber-700">Presensi Belum Dikirim</p>
                <p class="mt-1 font-black text-slate-950">{{ $attendanceDraftCount }}</p>
            </div>
            <div class="rounded-xl bg-cyan-50 px-4 py-3 ring-1 ring-cyan-100">
                <p class="text-xs font-black uppercase tracking-widest text-cyan-700">Hari Menunggu Pemeriksaan</p>
                <p class="mt-1 font-black text-slate-950">{{ $days->filter->pending()->count() }}</p>
            </div>
            <div class="rounded-xl bg-emerald-50 px-4 py-3 ring-1 ring-emerald-100">
                <p class="text-xs font-black uppercase tracking-widest text-emerald-700">Logbook Validasi Final</p>
                <p class="mt-1 font-black text-slate-950">{{ $logbookFinalCount }}</p>
            </div>
        </div>
    </section>
    <details class="rounded-lg border border-slate-200 bg-white p-4">
        <summary class="cursor-pointer font-bold text-cyan-800">Identitas Logbook Harian</summary>
        <dl class="mt-6 grid gap-x-8 gap-y-4 lg:grid-cols-2">
            @foreach($identityRows as $label => $value)
                <div class="border-b border-dashed border-slate-200 pb-3">
                    <dt class="text-sm font-black text-slate-700">{{ $label }}</dt>
                    <dd class="mt-1 text-lg font-semibold text-slate-950">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </details>
    <section class="bg-white p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xl font-bold">Catatan harian</h3>
            <a href="#riwayat" class="font-semibold text-cyan-800">Riwayat ({{ $days->count() }} hari)</a>
        </div>
        <form method="POST" action="{{ route('student.pkpa-operations.daily.store', $run) }}" id="daily-form" class="mt-4 scroll-mt-32 space-y-5">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Tanggal Praktik</span>
                <input name="attendance_date" id="attendance_date" type="date" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" required>
            </label>
                <label class="grid min-w-0 gap-2">
                    <span class="text-sm font-bold">Isian hari ini</span>
                    <select id="daily-mode" name="mode" class="w-full rounded-lg border border-slate-300 px-4 py-3">
                        <option value="both">Presensi &amp; logbook</option>
                        <option value="attendance">Presensi saja</option>
                        <option value="logbook">Logbook saja</option>
                    </select>
                </label>
            </div>
            <fieldset id="attendance-fields" class="min-w-0 border-t border-slate-200 pt-3">
                <legend class="pr-3 font-bold">Presensi</legend>
            <input type="hidden" name="attendance_record_id" id="attendance_record_id">
                <div class="grid gap-4 sm:grid-cols-3">
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Status Kehadiran</span>
                <select name="attendance_type" id="attendance_type" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base">
                    <option value="present">Hadir</option>
                    <option value="sick">Sakit</option>
                    <option value="permit">Izin</option>
                    <option value="institution_closed">Tempat tutup</option>
                </select>
            </label>
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Jam Masuk</span>
                <input name="check_in_time" id="check_in_time" type="time" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base">
            </label>
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Jam Pulang</span>
                <input name="check_out_time" id="check_out_time" type="time" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base">
            </label>
            <label class="grid gap-2 sm:col-span-3">
                <span class="text-sm font-black text-slate-700">Catatan Presensi</span>
                <textarea name="student_notes" id="student_notes" rows="2" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" placeholder="Tuliskan keterangan singkat bila diperlukan, misalnya kegiatan utama hari ini atau alasan jika jam tidak lengkap."></textarea>
            </label>
                </div>
            </fieldset>
            <p id="exemption" hidden class="border-l-4 border-cyan-500 bg-cyan-50 p-3 text-sm">Logbook tidak wajib. Hanya presensi yang disimpan.</p>
            <fieldset id="logbook-fields" class="min-w-0 space-y-4 border-t border-slate-200 pt-3">
                <legend class="pr-3 font-bold">Logbook</legend>
            <input type="hidden" name="id" id="logbook_id">
            <div id="logbook-edit-review" hidden class="border-l-4 border-amber-400 bg-amber-50 p-4">
                <p class="font-bold text-amber-950">Catatan Pemeriksa</p>
                <p id="logbook-edit-review-text" class="mt-2 whitespace-pre-wrap break-words text-sm text-amber-950"></p>
            </div>
                <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_16rem]">
                <label class="grid min-w-0 gap-2">
                    <span class="text-sm font-black text-slate-700">Unit atau Kegiatan</span>
                    <input name="title" id="logbook_title" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" placeholder="Contoh: Pelayanan resep, konseling pasien, stock opname" required>
                </label>
                <label class="grid min-w-0 gap-2">
                    <span class="text-sm font-black text-slate-700">Durasi Praktik dalam Menit</span>
                    <input name="practice_minutes" id="logbook_practice_minutes" type="number" min="0" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" placeholder="Contoh: 420">
                </label>
                </div>
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Uraian Aktivitas</span>
                <textarea name="activity_summary" id="logbook_activity_summary" rows="3" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" placeholder="Tuliskan aktivitas yang benar-benar dikerjakan hari ini secara runtut dan jelas." required></textarea>
            </label>
                <div class="grid gap-4 md:grid-cols-2">
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Kompetensi yang Dicapai</span>
                <textarea name="learning_outcomes" id="logbook_learning_outcomes" rows="3" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" placeholder="Tuliskan kompetensi, kemampuan, atau pembelajaran yang diperoleh dari aktivitas hari ini." required></textarea>
            </label>

            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Refleksi Mahasiswa</span>
                <textarea name="reflection" id="logbook_reflection" rows="3" class="w-full min-w-0 rounded-lg border border-slate-300 px-4 py-3 text-base" placeholder="Tuliskan refleksi singkat: hal yang dipahami, kesulitan, dan perbaikan untuk praktik berikutnya." required></textarea>
            </label>
                </div>
            <div class="border-y border-slate-200 py-5">
                <div class="flex flex-col gap-1 sm:flex-row sm:items-baseline sm:justify-between">
                    <div>
                        <h4 class="text-base font-black text-slate-900">Bukti Kegiatan</h4>
                        <p class="mt-1 text-sm text-slate-500">Simpan tautan bukti di Google Drive agar dapat langsung dikirim bersama logbook tanpa membebani penyimpanan sistem.</p>
                    </div>
                    <span class="text-xs font-bold text-slate-500">Opsional</span>
                </div>
                <div id="evidence-link-list" class="mt-4 space-y-3">
                    <div data-evidence-link-row class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end">
                        <label class="grid min-w-0 gap-2">
                            <span class="text-sm font-black text-slate-700">Tautan Bukti</span>
                            <input name="evidence_links[0][external_url]" type="url" class="rounded-xl border-slate-200 bg-white px-4 py-3 text-base" placeholder="https://drive.google.com/file/d/.../view">
                        </label>
                        <label class="grid min-w-0 gap-2">
                            <span class="text-sm font-black text-slate-700">Judul Bukti</span>
                            <input name="evidence_links[0][link_label]" class="rounded-xl border-slate-200 bg-white px-4 py-3 text-base" placeholder="Contoh: Foto kegiatan pelayanan resep">
                        </label>
                        <button type="button" data-remove-evidence-link class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700">Hapus</button>
                    </div>
                </div>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <button type="button" id="add-evidence-link" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-2 text-sm font-black text-cyan-800">Tambah Tautan Bukti</button>
                    <p class="text-xs text-slate-500">Tambahkan lebih dari satu tautan bila bukti kegiatan berada pada beberapa file atau folder.</p>
                </div>
                @error('external_url')
                    <span class="mt-3 block text-xs font-semibold text-rose-600">{{ $message }}</span>
                @enderror
            </div>
            </fieldset>
            <div class="flex flex-wrap gap-3 lg:col-span-2">
                <button id="attendance-submit-button" name="submission_action" value="submit" class="inline-flex min-h-14 flex-1 items-center justify-center rounded-2xl bg-cyan-700 px-5 py-3 text-base font-black text-white">Kirim catatan harian</button>
                <button id="attendance-draft-button" name="submission_action" value="draft" class="inline-flex min-h-14 items-center justify-center rounded-2xl border border-slate-200 bg-white px-5 py-3 text-sm font-black text-slate-700">Simpan sebagai Draf</button>
                <button type="button" id="attendance-reset-button" class="inline-flex min-h-14 items-center justify-center rounded-2xl border border-slate-200 px-5 py-3 text-base font-black text-slate-700">Form Baru</button>
            </div>
        </form>
    </section>
    <section id="riwayat" class="scroll-mt-28 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-xl font-bold">Riwayat harian</h3>
            <span class="text-sm text-slate-600">Tanggal terbaru</span>
        </div>
        @forelse($days as $day)
            @php($record = $day->attendance)
            @php($entry = $day->logbook)
            <article class="border-y border-slate-200 bg-white p-4">
                <header class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h4 class="font-bold">{{ ($record?->attendance_date ?? $entry->entry_date)->translatedFormat('l, d M Y') }}</h4>
                    @if($record && $entry && in_array($record->submission_status, $editableAttendanceStatuses, true) && in_array($entry->status, $editableLogbookStatuses, true) && ! $day->exempt())
                        <button type="button" data-edit-day class="font-semibold text-cyan-800">Edit keduanya</button>
                    @endif
                </header>
                <div class="grid items-start gap-3 xl:grid-cols-2">
                @if($record)
                    <details id="presensi-{{ $record->id }}" @if($record->submission_status === 'revision_requested') open @endif class="group scroll-mt-6 rounded-2xl {{ $record->submission_status === 'draft' ? 'border border-dashed border-slate-300 bg-slate-50 p-3' : 'bg-white p-4 ring-1 ring-slate-200' }}">
                        <summary class="flex cursor-pointer list-none flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-base font-black text-slate-950">Presensi {{ $record->attendance_date?->format('d M Y') }}</p>
                                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold ring-1 {{ $record->submission_status === 'draft' ? 'bg-slate-100 text-slate-600 ring-slate-200' : ($record->submission_status === 'submitted' ? 'bg-cyan-50 text-cyan-700 ring-cyan-200' : ($record->submission_status === 'approved' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200')) }}">{{ $attendanceStatuses[$record->submission_status] ?? str($record->submission_status)->replace('_', ' ')->headline() }}</span>
                                </div>
                                <p class="mt-1 text-sm text-slate-500">{{ \App\Support\PkpaDailyActivity::TYPES[$record->attendance_type] ?? $record->attendance_type }}{{ $record->check_in_time || $record->check_out_time ? ' / '.$record->check_in_time.' - '.$record->check_out_time : '' }}</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if(in_array($record->submission_status, $editableAttendanceStatuses, true))
                                    <button type="button" class="attendance-edit-button inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700"
                                        data-id="{{ $record->id }}"
                                        data-date="{{ $record->attendance_date?->format('Y-m-d') }}"
                                        data-type="{{ $record->attendance_type }}"
                                        data-check-in="{{ $record->check_in_time ? substr((string) $record->check_in_time, 0, 5) : '' }}"
                                        data-check-out="{{ $record->check_out_time ? substr((string) $record->check_out_time, 0, 5) : '' }}"
                                        data-notes="{{ e($record->student_notes ?? '') }}">{{ $record->submission_status === 'revision_requested' ? 'Perbaiki Presensi' : 'Edit Draft' }}</button>
                                    <form method="POST" action="{{ route('student.pkpa-attendance.destroy', $record) }}" onsubmit="return confirm('Hapus presensi draft ini?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 px-4 py-2 text-sm font-bold text-rose-700">Hapus</button>
                                    </form>
                                    <form method="POST" action="{{ route('student.pkpa-attendance.submit', $record) }}">
                                        @csrf
                                        <button class="inline-flex min-h-10 items-center justify-center rounded-xl bg-cyan-700 px-4 py-2 text-sm font-bold text-white">Kirim ke Pembimbing Dalam</button>
                                    </form>
                                @endif
                                <span class="inline-flex min-h-10 items-center justify-center rounded-xl border border-cyan-200 px-4 py-2 text-sm font-bold text-cyan-700 group-open:hidden">Lihat Detail</span>
                            </div>
                        </summary>
                        <div class="mt-4 grid gap-3 border-t border-dashed border-slate-200 pt-4 lg:grid-cols-2">
                            <div class="rounded-xl {{ $record->submission_status === 'draft' ? 'bg-amber-50 text-amber-900' : ($record->submission_status === 'submitted' ? 'bg-cyan-50 text-cyan-900' : 'bg-emerald-50 text-emerald-900') }} px-4 py-3 lg:col-span-2">
                                <p class="font-black">{{ $record->submission_status === 'draft' ? 'Draf belum dikirim' : ($record->submission_status === 'submitted' ? 'Sudah terkirim ke Pembimbing Dalam dan menunggu pemeriksaan' : 'Presensi sudah diperiksa') }}</p>
                                <p class="mt-1 text-sm">{{ $record->submission_status === 'draft' ? 'Anda masih dapat mengedit atau menghapus draf ini.' : ($record->submitted_at ? 'Dikirim pada '.$record->submitted_at->format('d M Y H:i') : 'Status kiriman tercatat pada sistem.') }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 px-4 py-3">
                                <p class="text-xs font-black uppercase tracking-widest text-slate-500">Tanggal Praktik</p>
                                <p class="mt-2 text-sm text-slate-800">{{ $record->attendance_date?->format('d M Y') }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 px-4 py-3">
                                <p class="text-xs font-black uppercase tracking-widest text-slate-500">Status Kehadiran</p>
                                <p class="mt-2 text-sm text-slate-800">{{ $record->attendance_type === 'present' ? 'Hadir' : str($record->attendance_type)->replace('_', ' ')->headline() }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 px-4 py-3">
                                <p class="text-xs font-black uppercase tracking-widest text-slate-500">Jam Masuk</p>
                                <p class="mt-2 text-sm text-slate-800">{{ $record->check_in_time ?: '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 px-4 py-3">
                                <p class="text-xs font-black uppercase tracking-widest text-slate-500">Jam Pulang</p>
                                <p class="mt-2 text-sm text-slate-800">{{ $record->check_out_time ?: '-' }}</p>
                            </div>
                            <div class="rounded-xl bg-slate-50 px-4 py-3 lg:col-span-2">
                                <p class="text-xs font-black uppercase tracking-widest text-slate-500">Catatan Presensi</p>
                                <p class="mt-2 text-sm leading-6 text-slate-800">{{ $record->student_notes ?: 'Belum ada catatan.' }}</p>
                            </div>
                            @if(filled($record->field_supervisor_notes))
                                <div class="border-l-4 border-amber-400 bg-amber-50 p-4 lg:col-span-2">
                                    <p class="text-sm font-black text-slate-900">Catatan Pemeriksa Presensi</p>
                                    <p class="mt-2 whitespace-pre-wrap break-words text-sm text-slate-900">{{ $record->field_supervisor_notes }}</p>
                                </div>
                            @endif
                        </div>
                    </details>
                @else
                    <button type="button" data-add="attendance" data-date="{{ $day->date }}" class="p-3 text-left font-semibold text-cyan-800">Lengkapi presensi</button>
                @endif
                @if($entry)
                    <details id="logbook-{{ $entry->id }}" @if($entry->status === 'revision_requested') open @endif class="group scroll-mt-6 rounded-2xl {{ $entry->status === 'draft' ? 'border border-dashed border-slate-300 bg-slate-50 p-3' : 'bg-white p-4 ring-1 ring-slate-200' }}">
                        <summary class="flex cursor-pointer list-none flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-base font-black text-slate-950">{{ $entry->title }}</p>
                                    <span class="inline-flex rounded-full bg-slate-50 px-3 py-1 text-xs font-bold text-slate-600 ring-1 ring-slate-200">{{ $entry->entry_date?->format('d M Y') }}</span>
                                    <span class="inline-flex rounded-full px-3 py-1 text-xs font-bold ring-1 {{ $entry->status === 'draft' ? 'bg-slate-100 text-slate-600 ring-slate-200' : ($entry->status === 'submitted' ? 'bg-cyan-50 text-cyan-700 ring-cyan-200' : ($entry->status === 'field_approved' ? 'bg-sky-50 text-sky-700 ring-sky-200' : ($entry->status === 'internal_approved' ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : 'bg-amber-50 text-amber-700 ring-amber-200'))) }}">{{ $logbookStatuses[$entry->status] ?? str($entry->status)->replace('_', ' ')->headline() }}</span>
                                </div>
                                <p class="mt-1 line-clamp-2 max-w-3xl text-sm text-slate-500">{{ $entry->activity_summary }}</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if(in_array($entry->status, $editableLogbookStatuses, true))
                                    <button type="button" class="logbook-edit-button inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700"
                                        data-id="{{ $entry->id }}"
                                        data-entry-date="{{ $entry->entry_date?->format('Y-m-d') }}"
                                        data-title="{{ $entry->title }}"
                                        data-activity-summary="{{ $entry->activity_summary }}"
                                        data-learning-outcomes="{{ $entry->learning_outcomes }}"
                                        data-reflection="{{ $entry->reflection }}"
                                        data-review-comments="{{ $entry->reviews->sortByDesc('id')->first()?->comments ?? '' }}"
                                        data-practice-minutes="{{ $entry->practice_minutes ?? '' }}">{{ $entry->status === 'revision_requested' ? 'Perbaiki Logbook' : 'Edit Draft' }}</button>
                                    <form method="POST" action="{{ route('student.pkpa-logbooks.destroy', $entry) }}" onsubmit="return confirm('Hapus logbook draft ini?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="inline-flex min-h-10 items-center justify-center rounded-xl border border-rose-200 px-4 py-2 text-sm font-bold text-rose-700">Hapus</button>
                                    </form>
                                @endif
                                <span class="inline-flex min-h-10 items-center justify-center rounded-xl border border-cyan-200 px-4 py-2 text-sm font-bold text-cyan-700 group-open:hidden">Lihat Detail</span>
                            </div>
                        </summary>
                        <div class="mt-4 grid gap-4 border-t border-dashed border-slate-200 pt-4 xl:grid-cols-[minmax(0,1fr)_320px]">
                            <div class="rounded-xl {{ in_array($entry->status, ['draft', 'revision_requested', 'rejected'], true) ? 'bg-amber-50 text-amber-900' : ($entry->status === 'submitted' ? 'bg-cyan-50 text-cyan-900' : ($entry->status === 'field_approved' ? 'bg-sky-50 text-sky-900' : 'bg-emerald-50 text-emerald-900')) }} px-4 py-3 xl:col-span-2">
                                <p class="font-black">{{ $entry->status === 'draft' ? 'Draf belum dikirim' : ($entry->status === 'submitted' ? 'Sudah terkirim ke Pembimbing Dalam' : ($entry->status === 'field_approved' ? 'Sudah disetujui Preseptor, menunggu Pembimbing Dalam' : ($entry->status === 'internal_approved' ? 'Tervalidasi final oleh Pembimbing Dalam' : 'Memerlukan tindak lanjut mahasiswa'))) }}</p>
                                <p class="mt-1 text-sm">{{ $entry->status === 'draft' ? 'Edit atau tambahkan bukti, lalu kirim ketika isi sudah lengkap.' : ($entry->submitted_at ? 'Dikirim pada '.$entry->submitted_at->format('d M Y H:i') : 'Status dicatat oleh sistem.') }}</p>
                            </div>
                            @if($entry->reviews->isNotEmpty())
                                <section class="min-w-0 border-l-4 border-amber-400 bg-amber-50 p-4 xl:col-span-2" aria-label="Catatan pemeriksa logbook">
                                    <h5 class="font-black text-slate-950">Catatan dan Riwayat Pemeriksaan</h5>
                                    @foreach($entry->reviews->sortByDesc('id') as $review)
                                        <div class="mt-3 border-t border-amber-200 pt-3">
                                            <p class="text-sm font-bold text-slate-800">{{ $review->reviewer_type === 'internal' ? 'Pembimbing Dalam' : 'Preseptor' }}{{ $review->reviewer ? ' · '.$review->reviewer->name : '' }} · {{ ['approved' => 'Disetujui', 'revision_requested' => 'Minta Revisi', 'rejected' => 'Ditolak'][$review->action] ?? 'Diperiksa' }}</p>
                                            <p class="mt-1 text-xs text-slate-600">{{ $review->reviewed_at?->format('d M Y H:i') }}</p>
                                            <p class="mt-2 whitespace-pre-wrap break-words text-sm text-slate-900">{{ $review->comments ?: 'Tidak ada catatan tambahan.' }}</p>
                                        </div>
                                    @endforeach
                                </section>
                            @endif
                            <div class="space-y-4">
                                <div class="grid gap-3 lg:grid-cols-2">
                                    <div class="rounded-xl bg-slate-50 px-4 py-3">
                                        <p class="text-xs font-black uppercase tracking-widest text-slate-500">Unit atau Kegiatan</p>
                                        <p class="mt-2 text-sm text-slate-800">{{ $entry->title }}</p>
                                    </div>
                                    <div class="rounded-xl bg-slate-50 px-4 py-3">
                                        <p class="text-xs font-black uppercase tracking-widest text-slate-500">Durasi Praktik</p>
                                        <p class="mt-2 text-sm text-slate-800">{{ $entry->practice_minutes ? $entry->practice_minutes.' menit' : '-' }}</p>
                                    </div>
                                </div>
                                <div class="rounded-xl bg-slate-50 px-4 py-3">
                                    <p class="text-xs font-black uppercase tracking-widest text-slate-500">Uraian Aktivitas</p>
                                    <p class="mt-2 text-sm leading-6 text-slate-800">{{ $entry->activity_summary }}</p>
                                </div>
                                <div class="grid gap-3 lg:grid-cols-2">
                                    <div class="rounded-xl bg-slate-50 px-4 py-3">
                                        <p class="text-xs font-black uppercase tracking-widest text-slate-500">Kompetensi yang Dicapai</p>
                                        <p class="mt-2 text-sm leading-6 text-slate-800">{{ $entry->learning_outcomes }}</p>
                                    </div>
                                    <div class="rounded-xl bg-slate-50 px-4 py-3">
                                        <p class="text-xs font-black uppercase tracking-widest text-slate-500">Refleksi Mahasiswa</p>
                                        <p class="mt-2 text-sm leading-6 text-slate-800">{{ $entry->reflection }}</p>
                                    </div>
                                </div>
                                <div class="rounded-xl bg-slate-50 px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-xs font-black uppercase tracking-widest text-slate-500">Bukti Kegiatan</p>
                                        <span class="text-xs font-semibold text-slate-500">{{ $entry->attachments->count() }} bukti</span>
                                    </div>
                                    <div class="mt-3 space-y-3">
                                        @forelse($entry->attachments as $attachment)
                                            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                                                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                                                    <div class="min-w-0">
                                                        <p class="text-sm font-bold text-slate-900">{{ $attachment->displayLabel() }}</p>
                                                        <p class="mt-1 text-xs text-slate-500">{{ $attachment->isExternalLink() ? 'Tautan eksternal / Google Drive' : 'File unggahan / '.$attachment->humanFileSize() }}</p>
                                                    </div>
                                                    <div class="flex flex-wrap gap-2">
                                                        @if($attachment->isExternalLink())
                                                            <a href="{{ $attachment->previewUrl() }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-cyan-200 bg-white px-4 py-2 text-sm font-bold text-cyan-700">Preview Link</a>
                                                            <a href="{{ $attachment->externalDownloadUrl() }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700">Buka Drive</a>
                                                        @else
                                                            <a href="{{ route('student.pkpa-logbooks.attachments.download', $attachment) }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-bold text-slate-700">Unduh File</a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        @empty
                                            <div class="rounded-xl border border-dashed border-slate-200 px-4 py-4 text-sm text-slate-500">Belum ada bukti yang dilampirkan.</div>
                                        @endforelse
                                    </div>
                                </div>
                            </div>
                            <div class="space-y-3">
                                @if(in_array($entry->status, $editableLogbookStatuses, true))
                                    <form method="POST" action="{{ route('student.pkpa-logbooks.attachment-links.store', $entry) }}" class="space-y-3 rounded-2xl border border-cyan-200 bg-cyan-50/60 p-4">
                                        @csrf
                                        <div>
                                            <p class="text-sm font-black text-slate-900">Tautan Bukti Google Drive</p>
                                            <p class="mt-1 text-xs leading-5 text-slate-500">Simpan tautan yang bisa dipreview agar reviewer membuka bukti yang sama.</p>
                                        </div>
                                        <input name="link_label" class="block w-full rounded-xl border-slate-200 px-4 py-3 text-sm" placeholder="Judul bukti, misalnya Foto pelayanan resep">
                                        <input name="external_url" class="block w-full rounded-xl border-slate-200 px-4 py-3 text-sm" placeholder="https://drive.google.com/file/d/.../view">
                                        <button class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-cyan-700 px-4 py-2 text-sm font-black text-white">Simpan Link Drive</button>
                                    </form>
                                    <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs leading-5 text-slate-600">
                                        Draf masih bisa diubah, disimpan ulang, atau dihapus sebelum dikirim untuk pemeriksaan.
                                    </div>
                                    <form method="POST" action="{{ route('student.pkpa-logbooks.submit', $entry) }}">@csrf<button class="inline-flex min-h-12 w-full items-center justify-center rounded-2xl bg-cyan-700 px-4 py-3 text-sm font-black text-white">Kirim ke Pembimbing Dalam</button></form>
                                @elseif($entry->status === 'submitted')
                                    <form method="POST" action="{{ route('student.pkpa-logbooks.attachment-links.store', $entry) }}" class="space-y-3 rounded-2xl border border-cyan-200 bg-cyan-50/60 p-4">
                                        @csrf
                                        <div>
                                            <p class="text-sm font-black text-slate-900">Bukti Susulan</p>
                                            <p class="mt-1 text-xs leading-5 text-slate-500">Bukti tambahan langsung terlihat oleh pemeriksa.</p>
                                        </div>
                                        <input name="link_label" class="block w-full rounded-xl border-slate-200 px-4 py-3 text-sm" placeholder="Judul bukti, misalnya Foto kegiatan 01 Sep">
                                        <input name="external_url" type="url" class="block w-full rounded-xl border-slate-200 px-4 py-3 text-sm" placeholder="https://drive.google.com/file/d/.../view" required>
                                        <button class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-cyan-700 px-4 py-2 text-sm font-black text-white">Simpan Bukti Susulan</button>
                                    </form>
                                    <div class="rounded-2xl border border-sky-100 bg-sky-50 px-4 py-3 text-xs leading-5 text-sky-900">
                                        Isi logbook tidak dapat diubah setelah dikirim. Tautan bukti susulan dapat ditambahkan selama masih menunggu pemeriksaan.
                                    </div>
                                @else
                                    <div class="rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs leading-5 text-slate-600">
                                        Logbook ini sudah masuk alur review sehingga tidak bisa diedit atau dihapus langsung dari sisi mahasiswa.
                                    </div>
                                @endif
                            </div>
                        </div>
                    </details>
                @elseif($day->exempt())
                    <p class="p-3 text-sm text-slate-600">Logbook tidak wajib</p>
                @else
                    <button type="button" data-add="logbook" data-date="{{ $day->date }}" class="p-3 text-left font-semibold text-cyan-800">Lengkapi logbook</button>
                @endif
                </div>
            </article>
        @empty
            <p class="bg-white p-4">Belum ada catatan harian.</p>
        @endforelse
    </section>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const openLinkedEntry = () => {
        const linkedEntry = document.getElementById(window.location.hash.slice(1));
        if (linkedEntry instanceof HTMLDetailsElement) linkedEntry.open = true;
    };
    openLinkedEntry();
    window.addEventListener('hashchange', openLinkedEntry);
    const form = document.getElementById('daily-form');
    const mode = document.getElementById('daily-mode');
    const attendanceFields = document.getElementById('attendance-fields');
    const logbookFields = document.getElementById('logbook-fields');
    const attendanceRecordId = document.getElementById('attendance_record_id');
    const attendanceDate = document.getElementById('attendance_date');
    const attendanceType = document.getElementById('attendance_type');
    const attendanceCheckIn = document.getElementById('check_in_time');
    const attendanceCheckOut = document.getElementById('check_out_time');
    const attendanceNotes = document.getElementById('student_notes');
    const logbookId = document.getElementById('logbook_id');
    const logbookTitle = document.getElementById('logbook_title');
    const logbookActivitySummary = document.getElementById('logbook_activity_summary');
    const logbookLearningOutcomes = document.getElementById('logbook_learning_outcomes');
    const logbookReflection = document.getElementById('logbook_reflection');
    const logbookPracticeMinutes = document.getElementById('logbook_practice_minutes');
    const evidenceLinkList = document.getElementById('evidence-link-list');
    const addEvidenceLinkButton = document.getElementById('add-evidence-link');
    let evidenceLinkIndex = 1;

    const addEvidenceLinkRow = () => {
        if (!evidenceLinkList || evidenceLinkList.children.length >= 10) {
            return;
        }

        const row = document.createElement('div');
        row.dataset.evidenceLinkRow = '';
        row.className = 'grid gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] lg:items-end';
        row.innerHTML = `
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Tautan Bukti</span>
                <input name="evidence_links[${evidenceLinkIndex}][external_url]" type="url" class="rounded-xl border-slate-200 bg-white px-4 py-3 text-base" placeholder="https://drive.google.com/file/d/.../view">
            </label>
            <label class="grid min-w-0 gap-2">
                <span class="text-sm font-black text-slate-700">Judul Bukti</span>
                <input name="evidence_links[${evidenceLinkIndex}][link_label]" class="rounded-xl border-slate-200 bg-white px-4 py-3 text-base" placeholder="Contoh: Foto kegiatan pelayanan resep">
            </label>
            <button type="button" data-remove-evidence-link class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-black text-slate-700">Hapus</button>`;
        evidenceLinkIndex += 1;
        evidenceLinkList.appendChild(row);
    };

    addEvidenceLinkButton?.addEventListener('click', addEvidenceLinkRow);
    evidenceLinkList?.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove-evidence-link]')) {
            event.target.closest('[data-evidence-link-row]')?.remove();
        }
    });
    function updateFields() {
        const absent = mode.value !== 'logbook' && attendanceType.value !== 'present';
        attendanceFields.hidden = attendanceFields.disabled = mode.value === 'logbook';
        logbookFields.hidden = logbookFields.disabled = mode.value === 'attendance' || absent;
        attendanceCheckIn.disabled = attendanceCheckOut.disabled = absent;
        document.getElementById('exemption').hidden = !absent;
        document.getElementById('attendance-submit-button').textContent = logbookFields.disabled
            ? 'Kirim presensi' : (attendanceFields.disabled ? 'Kirim logbook' : 'Kirim presensi & logbook');
    }
    function start(modeValue, date = '') {
        form.reset();
        attendanceRecordId.value = '';
        logbookId.value = '';
        mode.value = modeValue;
        attendanceDate.value = date;
        document.getElementById('logbook-edit-review').hidden = true;
        evidenceLinkList.replaceChildren();
        evidenceLinkIndex = 0;
        addEvidenceLinkRow();
        updateFields();
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    function editAttendance(button) {
        attendanceRecordId.value = button.dataset.id || '';
        attendanceDate.value = button.dataset.date || '';
        attendanceType.value = button.dataset.type || 'present';
        attendanceCheckIn.value = button.dataset.checkIn || '';
        attendanceCheckOut.value = button.dataset.checkOut || '';
        attendanceNotes.value = button.dataset.notes || '';
        updateFields();
    }
    function editLogbook(button) {
        logbookId.value = button.dataset.id || '';
        attendanceDate.value = button.dataset.entryDate || '';
        logbookTitle.value = button.dataset.title || '';
        logbookActivitySummary.value = button.dataset.activitySummary || '';
        logbookLearningOutcomes.value = button.dataset.learningOutcomes || '';
        logbookReflection.value = button.dataset.reflection || '';
        logbookPracticeMinutes.value = button.dataset.practiceMinutes || '';
        document.getElementById('logbook-edit-review-text').textContent = button.dataset.reviewComments || '';
        document.getElementById('logbook-edit-review').hidden = !button.dataset.reviewComments;
    }
    mode.addEventListener('change', updateFields);
    attendanceType.addEventListener('change', updateFields);
    document.getElementById('attendance-reset-button').addEventListener('click', () => start('both'));
    document.querySelectorAll('[data-add]').forEach(button => button.addEventListener('click', () => start(button.dataset.add, button.dataset.date)));
    document.querySelectorAll('.attendance-edit-button').forEach(button => button.addEventListener('click', () => {
        start('attendance');
        editAttendance(button);
    }));
    document.querySelectorAll('.logbook-edit-button').forEach(button => button.addEventListener('click', () => {
        start('logbook');
        editLogbook(button);
    }));
    document.querySelectorAll('[data-edit-day]').forEach(button => button.addEventListener('click', () => {
        start('both');
        const article = button.closest('article');
        editAttendance(article.querySelector('.attendance-edit-button'));
        editLogbook(article.querySelector('.logbook-edit-button'));
    }));
    const previous = @js(old('mode') ? session()->getOldInput() : []);
    if (previous.mode) {
        const links = Object.values(previous.evidence_links || {});
        links.slice(1).forEach(addEvidenceLinkRow);
        Object.entries(previous).forEach(([key, value]) => {
            const input = form.elements.namedItem(key);
            if (input && !['_token', 'submission_action'].includes(key)) input.value = value ?? '';
        });
        links.forEach((link, i) => {
            const inputs = evidenceLinkList.children[i]?.querySelectorAll('input');
            if (inputs) {
                inputs[0].value = link.external_url || '';
                inputs[1].value = link.link_label || '';
            }
        });
    }
    updateFields();
});
</script>
@endsection
