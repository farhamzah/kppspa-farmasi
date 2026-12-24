@php
    $record = $day->attendance;
    $entry = $day->logbook;
    $both = $day->attendanceReady() && $day->logbookReady();
    $target = $both ? 'Presensi & logbook' : ($day->attendanceReady() ? 'Presensi saja' : 'Logbook saja');
    $type = \App\Support\PkpaDailyActivity::TYPES[$record?->attendance_type] ?? '';
    $date = ($record?->attendance_date ?? $entry->entry_date)->translatedFormat('d M Y');
@endphp
<article class="px-4 py-2 text-sm">
    @if($tab === 'validation')
    <div class="grid gap-3 md:grid-cols-[11rem_12rem_minmax(0,1fr)] md:items-start">
        <div>
            <p class="font-bold">{{ $date }}</p>
            @if($tab === 'validation' && $selectable($day))
                <label class="mt-2 flex cursor-pointer items-center gap-2 font-semibold text-cyan-800">
                    <input type="checkbox" name="ids[]" form="bulk-validation" value="{{ $day->selection() }}" data-bulk-group="{{ $runId }}" class="h-5 w-5 accent-cyan-700">
                    {{ $target }}
                </label>
            @elseif($day->complete())
                <span class="text-emerald-700">Selesai</span>
            @endif
            @if($day->corrections()->isNotEmpty())<p class="font-semibold text-amber-800">Koreksi presensi</p>@endif
        </div>
        <div>
            <p class="font-semibold">Presensi {{ $type ? '· '.$type : '' }}</p>
            @if($record?->attendance_type === 'present')
                <p class="tabular-nums">{{ substr($record->check_in_time ?? '-', 0, 5) }} - {{ substr($record->check_out_time ?? '-', 0, 5) }}</p>
            @endif
            <p class="{{ $day->attendanceReady() ? 'text-amber-800' : 'text-slate-600' }}">{{ $day->attendanceLabel() }}</p>
        </div>
        <div class="min-w-0 break-words">
            <p class="font-semibold">{{ $entry?->title ?: 'Logbook' }}</p>
            <p class="{{ $day->logbookReady() ? 'text-amber-800' : 'text-slate-600' }}">{{ $day->logbookLabel() }}</p>
        </div>
    </div>
    @endif
    <details @if($day->corrections()->isNotEmpty()) open @endif>
        @if($tab === 'history')
            <summary class="grid cursor-pointer items-center gap-1 py-1 hover:bg-slate-50 md:grid-cols-[7rem_9rem_minmax(0,1fr)_auto] md:gap-3">
                <span class="font-semibold">{{ $date }}</span>
                <span class="text-slate-600">{{ $type ?: 'Tanpa presensi' }}
                    @if($record?->attendance_type === 'present')
                        <span class="block tabular-nums">{{ substr($record->check_in_time ?? '-', 0, 5) }} - {{ substr($record->check_out_time ?? '-', 0, 5) }}</span>
                    @endif
                </span>
                <span class="min-w-0 break-words">
                    {{ $entry?->title ?: ($day->exempt() ? 'Logbook tidak wajib' : 'Tanpa logbook') }}
                    @unless($day->complete())<span class="block font-semibold text-amber-800">{{ $day->outstandingLabel() }}</span>@endunless
                </span>
                <span class="flex items-center gap-3">
                    @if($day->complete())<span class="rounded-md bg-emerald-50 px-2 py-1 text-xs font-bold text-emerald-800">Selesai</span>@endif
                    <span class="font-semibold text-cyan-800">Rincian</span>
                </span>
            </summary>
            <div class="flex flex-wrap gap-3 border-t border-slate-100 py-2 text-slate-600">
                <span>Presensi: {{ $day->attendanceLabel() }}</span>
                <span>Logbook: {{ $day->logbookLabel() }}</span>
            </div>
        @else
        <summary class="cursor-pointer py-2 font-bold text-cyan-800">{{ $day->pending() ? 'Periksa & beri keputusan' : 'Lihat rincian' }}</summary>
        @endif
        <div class="grid gap-5 border-t border-slate-100 py-3 lg:grid-cols-2">
            @foreach(['attendance' => 'Presensi', 'logbook' => 'Logbook'] as $kind => $label)
                @php($isAttendance = $kind === 'attendance')
                @continue($isAttendance ? ! $record : ! $entry)
                <section class="min-w-0 space-y-2 break-words">
                    <h4 class="font-bold">{{ $label }}</h4>
                    @if($isAttendance)
                        <p class="whitespace-pre-line">{{ $record->student_notes ?: 'Tanpa catatan mahasiswa' }}</p>
                        @if($record->field_supervisor_notes)<p>Catatan pemeriksa: {{ $record->field_supervisor_notes }}</p>@endif
                    @else
                        <p class="whitespace-pre-line">{{ $entry->activity_summary }}</p>
                        <p>Kompetensi: {{ $entry->learning_outcomes }}</p>
                        <p>Refleksi: {{ $entry->reflection }}</p>
                        @if($entry->problems_encountered)<p>Kendala: {{ $entry->problems_encountered }}</p>@endif
                        @if($entry->follow_up_plan)<p>Tindak lanjut: {{ $entry->follow_up_plan }}</p>@endif
                        @if($entry->practice_minutes)<p>Durasi: {{ $entry->practice_minutes }} menit</p>@endif
                        <a class="inline-block font-semibold text-cyan-800 underline" href="{{ route('internal-supervisor.pkpa-operations.show', ['run' => $run, 'logbook' => $entry]) }}">Detail logbook &amp; bukti</a>
                    @endif
                    @if($isAttendance ? $day->attendanceReady() : $day->logbookReady())
                        <form method="POST" action="{{ $isAttendance ? route('internal-supervisor.pkpa-attendance.review', $record) : route('internal-supervisor.pkpa-logbooks.monitoring', $entry) }}" class="space-y-2">
                            @csrf
                            <label class="block">Catatan {{ strtolower($label) }} (wajib untuk revisi atau penolakan)
                                <textarea name="{{ $isAttendance ? 'notes' : 'comments' }}" rows="2" maxlength="1000" class="mt-1 block w-full rounded-lg border border-slate-300 p-2"></textarea>
                            </label>
                            <div class="flex flex-wrap gap-2 font-semibold">
                                <button name="action" value="approved" class="min-h-10 rounded-lg border border-cyan-300 px-3 text-cyan-800">Setujui {{ strtolower($label) }}</button>
                                <button name="action" value="revision_requested" class="min-h-10 px-2 text-amber-800">Minta revisi</button>
                                <button name="action" value="rejected" class="min-h-10 px-2 text-rose-700">Tolak</button>
                            </div>
                        </form>
                    @endif
                </section>
            @endforeach
        </div>
        @if($both)
            <form method="POST" action="{{ route('internal-supervisor.pkpa-operations.approve-days') }}">
                @csrf
                <input type="hidden" name="ids[]" value="{{ $day->selection() }}">
                <button class="min-h-11 rounded-lg bg-cyan-700 px-4 font-bold text-white">Setujui presensi &amp; logbook</button>
            </form>
        @endif
        @foreach($day->corrections() as $correction)
            <form method="POST" action="{{ route('internal-supervisor.pkpa-attendance.corrections.review', $correction) }}" class="mt-4 grid gap-3 border-t border-slate-200 pt-4">
                @csrf
                <p class="text-sm font-bold">Permintaan koreksi</p><p class="whitespace-pre-line text-sm">{{ $correction->reason }}</p>
                <dl class="grid gap-1 text-sm">@foreach($correction->proposed_snapshot ?? [] as $key => $value)<div><dt class="inline font-semibold">{{ ['attendance_date' => 'Tanggal', 'attendance_type' => 'Kehadiran', 'check_in_time' => 'Jam masuk', 'check_out_time' => 'Jam pulang', 'student_notes' => 'Catatan'][$key] ?? $key }}:</dt><dd class="inline break-words"> {{ is_scalar($value) ? $value : '-' }}</dd></div>@endforeach</dl>
                <label class="grid gap-2 text-sm">Catatan koreksi<input name="notes" maxlength="1000" class="h-11 border border-slate-300 px-3"></label>
                <div class="flex gap-2"><button name="action" value="approved" class="min-h-11 rounded-lg bg-cyan-700 px-3 text-sm font-bold text-white">Setujui Koreksi</button><button name="action" value="rejected" class="min-h-11 rounded-lg border border-rose-300 px-3 text-sm font-bold text-rose-700">Tolak Koreksi</button></div>
            </form>
        @endforeach
    </details>
</article>
