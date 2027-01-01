<form method="POST" enctype="multipart/form-data" action="{{ route('pkpa-compre.ia.store', $iaEnrollmentId) }}" class="mt-3 flex flex-wrap items-end gap-3">
    @csrf
    <div class="min-w-0 flex-1 basis-64">
        <label for="ia-file-{{ $iaEnrollmentId }}" class="block text-sm font-semibold">Berkas IA Sidang II (PDF, maks. 20 MB)</label>
        <input id="ia-file-{{ $iaEnrollmentId }}" type="file" name="ia_file" accept="application/pdf,.pdf" required class="mt-1 block w-full min-w-0 rounded-md border border-slate-300 p-2 text-sm">
        @error('ia_file')<p class="mt-1 text-sm text-rose-800" role="alert">{{ $message }}</p>@enderror
    </div>
    <button type="submit" class="min-h-11 shrink-0 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Unggah IA</button>
</form>
