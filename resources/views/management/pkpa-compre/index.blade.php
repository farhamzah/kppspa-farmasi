@extends('layouts.app')
@section('title', 'Penguji Eksternal Komprehensif')
@section('page_title', 'Penguji Eksternal Komprehensif')
@section('content')
<div class="space-y-6">
    <x-pkpa.evaluation-nav />
    <x-pkpa.compre-nav :program-id="$programId" />
    <div class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-200 pb-4">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <label for="program-filter" class="text-sm font-semibold">Program</label>
            <select id="program-filter" name="program_id" class="max-w-full rounded-lg border border-slate-300 p-2">
                @foreach($programs as $program)<option value="{{ $program->id }}" @selected($programId == $program->id)>{{ $program->code }}</option>@endforeach
            </select>
            <button class="rounded-lg bg-cyan-700 px-4 py-2 font-semibold text-white">Terapkan</button>
        </form>
        @if($students->isNotEmpty())
            <a class="inline-flex min-h-10 items-center rounded-md bg-cyan-700 px-3 text-sm font-semibold text-white" href="#tambah-penguji" onclick="document.getElementById('tambah-penguji').open = true">Tambah Penguji</a>
        @endif
    </div>
    @if($errors->any())<div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>@endif
    @if(session('status'))<p role="status" class="border border-cyan-200 bg-white p-3 text-cyan-900">{{ session('status') }}</p>@endif
    <section class="min-w-0 rounded-lg border border-slate-200 bg-white p-4">
        <h2 class="mb-3 text-lg font-bold">Tautan Penilaian Penguji Eksternal</h2>
        <p id="copy-status" role="status" aria-live="polite" class="mb-3 text-sm font-semibold text-cyan-800"></p>
        <div class="mb-4 flex flex-wrap items-center gap-4 border-y border-slate-200 py-3">
            <label class="flex items-center gap-2 text-sm"><input id="select-messages" type="checkbox" class="h-4 w-4"> Pilih semua penguji di halaman ini</label>
            <button id="copy-selected-messages" type="button" disabled class="min-h-10 rounded-md bg-cyan-700 px-3 font-semibold text-white disabled:opacity-50">Salin Pesan WA Terpilih (0)</button>
        </div>
        <form id="manage-links" method="POST" action="{{ route('management.pkpa-compre.manage-selected') }}" class="mb-4 flex flex-wrap items-end gap-3 border-b border-slate-200 pb-4">
            @csrf
            <input type="hidden" name="program_id" value="{{ $programId }}">
            <label class="text-sm font-semibold">Tindakan<select name="action" id="link-action" class="si-input"><option value="replace">Ganti tautan</option><option value="revoke">Cabut akses</option></select></label>
            <label id="link-expiry-label" class="text-sm font-semibold">Batas baru (WIB)<input name="expires_at" type="datetime-local" required class="si-input"></label>
            <label class="text-sm font-semibold">Alasan<input name="reason" required maxlength="1500" class="si-input"></label>
            <label class="text-sm"><input type="checkbox" name="confirm" value="1" required> Tautan lama tidak berlaku lagi</label>
            <button id="manage-selected" disabled class="min-h-10 rounded-md bg-cyan-700 px-3 font-semibold text-white disabled:opacity-50">Ganti Terpilih (0)</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-100 text-slate-600"><tr><th class="p-3">Penguji / instansi</th><th class="p-3">Sidang</th><th class="p-3">Nilai final</th><th class="p-3">Akses</th><th class="p-3">Tindakan</th></tr></thead>
                <tbody class="divide-y divide-slate-200">
                @forelse($links as $link)
                    <tr>
                        <td class="p-3"><input type="checkbox" form="manage-links" name="link_ids[]" value="{{ $link->id }}" data-bulk-message="{{ $link->shareUrl() ? $link->shareMessage() : '' }}" aria-label="Pilih penguji {{ $link->examiner_name }}" class="mr-2 h-4 w-4"><strong>{{ $link->examiner_name }}</strong><div>{{ $link->institution }}</div></td>
                        <td class="p-3">{{ $link->exam_label }}<div>{{ $link->exam_date->format('d/m/Y') }}</div></td>
                        <td class="p-3">{{ $link->submitted_count }} / {{ $link->scores_count }} mahasiswa</td>
                        <td class="p-3">{{ $link->revoked_at ? 'Dicabut' : ($link->isAvailable() ? ($link->scores_count > 0 && $link->submitted_count == $link->scores_count ? 'Selesai dinilai' : 'Aktif') : 'Kedaluwarsa') }}<div class="text-xs text-slate-500">Batas: {{ $link->expires_at->format('d/m/Y H:i') }} WIB</div></td>
                        <td class="p-3">
                            <div class="flex min-w-48 flex-wrap items-center gap-2">
                                @if($link->shareUrl())
                                    <button type="button" data-copy-text="{{ $link->shareUrl() }}" class="min-h-10 rounded-md border border-cyan-700 px-3 text-sm font-semibold text-cyan-800">Salin tautan</button>
                                    <button type="button" data-copy-text="{{ $link->shareMessage() }}" class="min-h-10 rounded-md border border-slate-300 px-3 text-sm font-semibold">Salin pesan WA</button>
                                @elseif($link->isAvailable())
                                    <span class="text-xs text-amber-800">Tautan lama tidak tersimpan. Terbitkan ulang melalui Kelola bila diperlukan.</span>
                                @endif
                                <a class="font-bold text-cyan-700 underline" href="{{ route('management.pkpa-compre.show', $link) }}">Kelola</a>
                            </div>
                        </td>
                    </tr>
                @empty<tr><td colspan="5" class="p-5 text-slate-500">Belum ada penugasan penguji.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $links->links() }}</div>
    </section>
    <details id="tambah-penguji" class="scroll-mt-24 rounded-lg border border-slate-200 bg-white p-4" @if($errors->any()) open @endif>
        <summary class="cursor-pointer font-bold">Tambah Penguji dan Buat Tautan</summary>
        <form method="POST" action="{{ route('management.pkpa-compre.store') }}" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" name="pkpa_program_id" value="{{ $programId }}">
            <div class="grid gap-4 md:grid-cols-2">
                <label class="block text-sm font-semibold">Tahap sidang
                    <select name="stage" required class="si-input min-h-11">
                        @foreach(['I', 'II'] as $stage)
                            <option value="{{ $stage }}" @selected(old('stage', 'I') === $stage)>Tahap {{ $stage }}: {{ \App\Support\PkpaComprePolicy::domainLabel($stage) }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach(['examiner_name' => 'Nama penguji', 'institution' => 'Instansi', 'contact' => 'Kontak (opsional)'] as $field => $label)
                    <label class="block text-sm font-semibold">{{ $label }}<input name="{{ $field }}" value="{{ old($field) }}" maxlength="200" @required($field !== 'contact') class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
                @endforeach
                <label class="block text-sm font-semibold">Tanggal sidang<input type="date" name="exam_date" value="{{ old('exam_date') }}" required class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
                <label class="block text-sm font-semibold">Tautan berlaku sampai (WIB)<input type="datetime-local" name="expires_at" value="{{ old('expires_at') }}" required class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2"></label>
            </div>
            <fieldset>
                <legend class="mb-2 text-sm font-semibold">Mahasiswa yang diuji</legend>
                <input type="search" id="student-search" aria-label="Cari mahasiswa" placeholder="Cari nama atau NIM" class="mb-2 min-h-11 w-full rounded-lg border border-slate-300 px-3 py-2">
                <div class="max-h-72 overflow-y-auto divide-y divide-slate-100 border border-slate-200">
                    @forelse($students as $student)
                        <label data-student class="flex cursor-pointer items-center gap-3 p-3 text-sm [&[hidden]]:hidden"><input type="checkbox" name="enrollment_ids[]" value="{{ $student->id }}" @checked(in_array($student->id, old('enrollment_ids', []))) class="h-4 w-4 shrink-0"><span>{{ $student->student_name_snapshot }}<span class="ml-2 text-slate-500">{{ $student->student_number }}</span></span></label>
                    @empty<p class="p-3 text-sm text-slate-500">Tidak ada peserta aktif/selesai pada program ini.</p>@endforelse
                </div>
            </fieldset>
            <button class="min-h-11 rounded-lg bg-cyan-700 px-5 py-3 font-bold text-white">Buat Tautan Penilaian</button>
        </form>
    </details>
</div>
<script>
async function copyExaminerMessage(text) {
    const status = document.getElementById('copy-status');
    try {
        await navigator.clipboard.writeText(text);
        status.textContent = 'Tersalin. Bagikan secara pribadi kepada penguji yang bersangkutan.';
    } catch (_) {
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('aria-label', 'Teks untuk disalin secara manual');
        field.className = 'my-3 w-full rounded-md border border-slate-300 p-3 text-sm';
        field.readOnly = true;
        document.getElementById('manual-copy')?.remove();
        field.id = 'manual-copy';
        status.after(field);
        field.focus();
        field.select();
        status.textContent = 'Penyalinan otomatis tidak tersedia. Teks berikut sudah dipilih untuk disalin.';
    }
}
document.querySelectorAll('[data-copy-text]').forEach(button => button.addEventListener('click', () => copyExaminerMessage(button.dataset.copyText)));
const messageChoices = [...document.querySelectorAll('[data-bulk-message]')];
const messageAll = document.getElementById('select-messages');
const messageCopy = document.getElementById('copy-selected-messages');
function updateMessageSelection() {
    const count = messageChoices.filter(input => input.checked).length;
    const copyCount = messageChoices.filter(input => input.checked && input.dataset.bulkMessage).length;
    messageCopy.disabled = copyCount === 0;
    messageCopy.textContent = `Salin Pesan WA Terpilih (${copyCount})`;
    const manageButton = document.getElementById('manage-selected');
    manageButton.disabled = count === 0;
    manageButton.textContent = (document.getElementById('link-action').value === 'replace' ? 'Ganti' : 'Cabut') + ` Terpilih (${count})`;
    messageAll.disabled = messageChoices.length === 0;
    messageAll.checked = count > 0 && count === messageChoices.length;
    messageAll.indeterminate = count > 0 && count < messageChoices.length;
}
messageAll.addEventListener('change', () => { messageChoices.forEach(input => { input.checked = messageAll.checked; }); updateMessageSelection(); });
messageChoices.forEach(input => input.addEventListener('change', updateMessageSelection));
messageCopy.addEventListener('click', () => {
    const selected = messageChoices.filter(input => input.checked && input.dataset.bulkMessage);
    if (!selected.length || !confirm('Pesan berisi tautan pribadi beberapa penguji. Kirim masing-masing hanya kepada penerimanya, bukan sekaligus ke grup. Lanjutkan menyalin?')) return;
    copyExaminerMessage(selected.map(input => input.dataset.bulkMessage).join('\n\n--------------------\n\n'));
});
updateMessageSelection();
document.getElementById('link-action').addEventListener('change', function () {
    const expiry = document.querySelector('[name="expires_at"]');
    expiry.required = this.value === 'replace';
    expiry.disabled = this.value !== 'replace';
    document.getElementById('link-expiry-label').hidden = this.value !== 'replace';
    updateMessageSelection();
});
document.getElementById('manage-links').addEventListener('submit', event => {
    if (!confirm('Proses penguji terpilih? Tautan lama, termasuk yang sudah dibagikan dalam PDF, tidak dapat dipakai lagi. Nilai tetap tersimpan.')) event.preventDefault();
});
document.getElementById('student-search').addEventListener('input', function () {
    const query = this.value.toLocaleLowerCase();
    document.querySelectorAll('[data-student]').forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase().includes(query); });
});
</script>
@endsection
