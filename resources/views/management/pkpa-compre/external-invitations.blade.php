@extends('layouts.app')
@section('title', 'Surat Undangan '.($recipientType === 'internal' ? 'Internal' : 'Eksternal'))
@section('page_title', 'Surat Undangan '.($recipientType === 'internal' ? 'Internal' : 'Eksternal'))
@section('content')
<div class="space-y-4">
    <x-pkpa.evaluation-nav />
    <x-pkpa.compre-nav :program-id="$programId" />
    <nav aria-label="Jenis undangan" class="flex gap-4 border-b border-slate-200">
        @foreach(['external' => 'Penguji Eksternal', 'internal' => 'Penguji Internal & Ketua Sidang'] as $type => $label)
            <a href="{{ route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $programId, 'recipient_type' => $type]) }}" @if($type === $recipientType) aria-current="page" @endif class="py-3 text-sm font-semibold {{ $type === $recipientType ? 'border-b-2 border-cyan-700 text-cyan-800' : 'text-slate-600' }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if(session('status'))<p role="status" class="border-l-4 border-cyan-700 bg-cyan-50 p-3 text-sm text-cyan-900">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert" class="text-red-700">{{ $errors->first() }}</p>@endif
    <form method="POST" action="{{ route('management.pkpa-compre.invitation-drafts.store') }}" class="flex flex-wrap items-end gap-3">
        @csrf
        <input type="hidden" name="recipient_type" value="{{ $recipientType }}">
        <label class="text-sm font-semibold">Program
            <select name="program_id" required class="si-input min-h-11">
                @foreach($programs as $program)<option value="{{ $program->id }}" @selected($programId == $program->id)>{{ $program->code }}</option>@endforeach
            </select>
        </label>
        <button class="min-h-11 rounded-md bg-cyan-700 px-4 font-semibold text-white">Buat Draf dari Jadwal</button>
    </form>
    <section class="rounded-lg border border-slate-200 bg-white p-4 sm:p-6">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-bold">Draf Undangan Penguji</h2>
            <span class="text-sm text-slate-600">{{ $drafts->total() }} draf tersimpan</span>
        </div>
        <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
            <input type="hidden" name="recipient_type" value="{{ $recipientType }}">
            @if($programId)<input type="hidden" name="program_id" value="{{ $programId }}">@endif
            <label class="min-w-0 max-w-md flex-1 text-sm font-semibold">Cari penguji
                <input type="search" name="q" value="{{ $search }}" maxlength="150" placeholder="Nama penguji" class="mt-1 block min-h-11 w-full rounded-md border-slate-300 px-3 text-sm">
            </label>
            <button class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-semibold text-white">Cari</button>
            @if($search !== '')<a class="inline-flex min-h-11 items-center rounded-md border border-slate-300 px-3 text-sm font-semibold" href="{{ route('management.pkpa-compre.invitation-drafts.index', ['program_id' => $programId ?: null, 'recipient_type' => $recipientType]) }}">Reset</a>@endif
        </form>
        <form id="authorize-selected" method="POST" action="{{ route('management.pkpa-compre.invitation-drafts.authorize-selected') }}" class="mb-4 flex flex-wrap items-center gap-3">
            @csrf
            <input type="hidden" name="recipient_type" value="{{ $recipientType }}">
            <input type="hidden" name="program_id" value="{{ $programId }}">
            <label><input type="checkbox" id="select-letters"> Pilih semua di halaman ini</label>
            <label class="text-sm"><input type="checkbox" name="confirm" value="1" required> Jadwal dan penerima sudah diperiksa</label>
            <button id="authorize-batch" disabled class="min-h-11 rounded-md bg-cyan-700 px-4 font-semibold text-white disabled:opacity-50">Sahkan Terpilih (0)</button>
        </form>
        <ul class="divide-y divide-slate-200 border-y border-slate-200">
            <li class="py-3">
                <form id="cancel-selected" method="POST" action="{{ route('management.pkpa-compre.invitation-drafts.cancel-selected') }}" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <input type="hidden" name="recipient_type" value="{{ $recipientType }}">
                    <input type="hidden" name="program_id" value="{{ $programId }}">
                    <label class="text-sm"><input id="select-cancellations" type="checkbox"> Pilih semua surat disahkan di halaman ini</label>
                    <label class="text-sm">Alasan pembatalan <input name="reason" required minlength="5" maxlength="1000" class="rounded-md border border-slate-300 p-2" value="Perbaikan jabatan dan tata letak pengesahan"></label>
                    <label class="text-sm"><input type="checkbox" name="confirm" value="1" required> Nonaktifkan QR validasi surat terpilih</label>
                    <button id="cancel-batch" disabled class="min-h-11 rounded-md border border-rose-300 px-4 font-semibold text-rose-800 disabled:opacity-50">Batalkan Terpilih (0)</button>
                </form>
            </li>
            @forelse($drafts as $draft)
                @php($sessions = collect($draft->schedule_snapshot['sessions']))
                <li class="flex flex-col items-start justify-between gap-3 py-3 sm:flex-row sm:items-center">
                    <div>
                        <p class="font-semibold">
                            @if(!$draft->authorized_at && $sessions->isNotEmpty())<input type="checkbox" form="authorize-selected" name="draft_ids[]" value="{{ $draft->id }}" data-letter-choice aria-label="Pilih surat {{ $draft->recipient_name }}">@endif
                            @if($draft->authorized_at)<input type="checkbox" form="cancel-selected" name="draft_ids[]" value="{{ $draft->id }}" data-cancel-choice aria-label="Pilih pembatalan surat {{ $draft->recipient_name }}">@endif
                            {{ $draft->recipient_name }}
                        </p>
                        <p class="text-sm text-slate-600">
                            {{ $sessions->pluck('date')->unique()->map(fn ($date) => \Illuminate\Support\Carbon::parse($date)->locale('id')->translatedFormat('j M Y'))->implode(', ') }}
                            / {{ $sessions->count() }} sesi
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-md bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-900">{{ $draft->authorized_at ? 'Disahkan' : ($sessions->isEmpty() ? 'Tidak ada sesi aktif' : 'Belum disahkan') }}</span>
                        <a class="rounded-md border border-cyan-700 px-3 py-2 text-sm font-semibold text-cyan-800" href="{{ route('management.pkpa-compre.invitation-drafts.show', ['draft' => $draft, 'q' => $search ?: null]) }}">{{ $draft->authorized_at ? 'Buka Surat' : 'Pratinjau & Sahkan' }}</a>
                        @if($draft->authorized_at)
                            <a class="rounded-md border border-rose-300 px-3 py-2 text-sm font-semibold text-rose-800" href="{{ route('management.pkpa-compre.invitation-drafts.show', $draft) }}#batalkan-pengesahan">Batalkan untuk Revisi</a>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-4 text-sm text-slate-600">{{ $search === '' ? 'Belum ada draf surat undangan '.($recipientType === 'internal' ? 'internal.' : 'eksternal.') : 'Tidak ada penguji yang cocok dengan pencarian.' }}</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $drafts->links() }}</div>
    </section>
</div>
<script>
const letterChoices = [...document.querySelectorAll('[data-letter-choice]')];
const cancelChoices = [...document.querySelectorAll('[data-cancel-choice]')];
const cancelAll = document.getElementById('select-cancellations');
function updateCancellations() {
    const count = cancelChoices.filter(input => input.checked).length;
    const button = document.getElementById('cancel-batch');
    button.disabled = count === 0;
    button.textContent = 'Batalkan Terpilih (' + count + ')';
    cancelAll.disabled = cancelChoices.length === 0;
    cancelAll.checked = count > 0 && count === cancelChoices.length;
    cancelAll.indeterminate = count > 0 && count < cancelChoices.length;
}
cancelAll.addEventListener('change', () => { cancelChoices.forEach(input => input.checked = cancelAll.checked); updateCancellations(); });
cancelChoices.forEach(input => input.addEventListener('change', updateCancellations));
document.getElementById('cancel-selected').addEventListener('submit', event => {
    if (!confirm('Batalkan pengesahan surat terpilih? QR validasi surat lama tidak berlaku. Jadwal, nilai, dan tautan penilaian tetap.')) event.preventDefault();
});
updateCancellations();
const letterAll = document.getElementById('select-letters');
const updateLetters = () => {
    const count = letterChoices.filter(input => input.checked).length;
    const button = document.getElementById('authorize-batch');
    button.disabled = count === 0;
    button.textContent = 'Sahkan Terpilih (' + count + ')';
    letterAll.checked = count > 0 && count === letterChoices.length;
    letterAll.indeterminate = count > 0 && count < letterChoices.length;
};
letterAll.addEventListener('change', () => { letterChoices.forEach(input => input.checked = letterAll.checked); updateLetters(); });
letterChoices.forEach(input => input.addEventListener('change', updateLetters));
document.getElementById('authorize-selected').addEventListener('submit', event => {
    if (!confirm('Sahkan surat terpilih dengan tanggal 22 Desember 2026?')) event.preventDefault();
});
</script>
@endsection
