<p data-workbench-notice role="status" class="hidden rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900"></p>
<dialog data-score-workbench aria-labelledby="score-workbench-title" class="fixed inset-y-0 left-auto right-0 m-0 h-dvh max-h-none w-full max-w-none overflow-clip border-l border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-slate-900/30 sm:max-w-[54rem]">
    <div class="flex h-full min-h-0 flex-col">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-white px-4 py-3 sm:px-6">
            <h2 id="score-workbench-title" tabindex="-1" class="text-sm font-bold">Formulir Penilaian</h2>
            <div class="flex items-center gap-1.5">
                <button data-workbench-prev type="button" aria-label="Penilaian sebelumnya" title="Penilaian sebelumnya" class="grid size-10 place-items-center rounded-md border border-slate-300 text-lg disabled:opacity-35">&larr;</button>
                <button data-workbench-next type="button" aria-label="Penilaian berikutnya" title="Penilaian berikutnya" class="grid size-10 place-items-center rounded-md border border-slate-300 text-lg disabled:opacity-35">&rarr;</button>
                <button data-workbench-close type="button" aria-label="Tutup formulir" title="Tutup formulir" class="grid size-10 place-items-center rounded-md border border-slate-300 text-xl">&times;</button>
            </div>
        </header>
        <p data-workbench-error role="alert" class="hidden border-b border-rose-200 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-900 sm:px-6"></p>
        <p data-workbench-success role="status" class="hidden border-b border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-900 sm:px-6"></p>
        <div data-workbench-body class="min-h-0 flex-1 overflow-y-auto overscroll-contain bg-slate-50 px-4 py-4 sm:px-6"></div>
        <footer data-workbench-toolbar class="hidden border-t border-slate-200 bg-white px-4 py-3 sm:px-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <button data-workbench-missing type="button" class="text-xs font-semibold text-cyan-800 hover:underline">Butir belum diisi</button>
                <div class="flex flex-wrap gap-2">
                    <button data-workbench-save type="button" class="min-h-11 rounded-md border border-slate-300 px-3 text-sm font-semibold">Simpan Draf</button>
                    <button data-workbench-submit type="button" class="min-h-11 rounded-md bg-cyan-700 px-4 text-sm font-bold text-white">Kirim &amp; Lanjut</button>
                </div>
            </div>
        </footer>
    </div>
</dialog>
