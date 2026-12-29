@if($score->hasAssessmentInput())
    <p class="mt-2 text-sm text-slate-600">Penggantian ditutup: penilai sudah mengisi nilai atau catatan.</p>
@else
    @php
        $editingReplacement = (int) old('score_id') === (int) $score->id;
        $replacementOld = fn ($key, $default = '') => $editingReplacement ? old($key, $default) : $default;
    @endphp
    <details class="mt-3 border-y border-slate-200 py-3" @if($editingReplacement) open @endif>
        <summary class="cursor-pointer text-sm font-semibold text-cyan-800">{{ $slot === 'chair' ? 'Ganti Ketua Sidang' : 'Ganti Penguji' }}</summary>
        <form method="POST" action="{{ route('management.pkpa-compre.sessions.replace-assessor', $session) }}" class="mt-3 grid gap-3 text-sm sm:grid-cols-2" data-replacement-form>
            @csrf
            <input type="hidden" name="slot" value="{{ $isExternal ? 'external' : $slot }}">
            <input type="hidden" name="score_id" value="{{ $score->id }}">
            <input type="hidden" name="version" value="{{ $score->version }}">
            <p class="sm:col-span-2">Sesi: <strong>{{ $score->student_name_snapshot }}</strong> / {{ $session->starts_at->format('d/m/Y H:i') }} WIB. Penilai lama: <strong>{{ $score->assessor_name_snapshot ?? $session->externalScore->examinerLink->examiner_name }}</strong>.</p>
            @if($isExternal)
                <label class="font-semibold sm:col-span-2">Penguji pengganti
                    <select name="replacement_link_id" class="si-input mt-1 block min-h-11 w-full">
                        <option value="">Penguji baru (buat tautan)</option>
                        @foreach($replacementLinks as $candidate)
                            <option value="{{ $candidate->id }}" @selected((string) $replacementOld('replacement_link_id') === (string) $candidate->id)>{{ $candidate->examiner_name }} / {{ $candidate->institution }} / Tautan #{{ $candidate->id }}</option>
                        @endforeach
                    </select>
                </label>
                <div data-new-external class="grid gap-3 sm:col-span-2 sm:grid-cols-2">
                    <label class="font-semibold">Nama lengkap pengganti<input name="examiner_name" maxlength="200" value="{{ $replacementOld('examiner_name') }}" class="si-input mt-1 block min-h-11 w-full"></label>
                    <label class="font-semibold">Instansi<input name="institution" maxlength="200" value="{{ $replacementOld('institution') }}" class="si-input mt-1 block min-h-11 w-full"></label>
                    <label class="font-semibold">Batas tautan (WIB)<input type="datetime-local" name="expires_at" value="{{ $replacementOld('expires_at', $session->ends_at->copy()->max(now())->addDays(7)->format('Y-m-d\TH:i')) }}" class="si-input mt-1 block min-h-11 w-full"></label>
                </div>
            @else
                <label class="font-semibold sm:col-span-2">{{ $slot === 'chair' ? 'Ketua pengganti' : 'Penguji pengganti' }}
                    <select name="replacement_user_id" required class="si-input mt-1 block min-h-11 w-full">
                        <option value="">Pilih akun pengganti</option>
                        @foreach($replacementAssessors as $candidate)
                            @if(!$session->internalScores->contains('assessor_user_id', $candidate->id) && ($slot !== 'chair' || $candidate->hasRole('pembimbing_dalam')))
                                <option value="{{ $candidate->id }}" @selected((string) $replacementOld('replacement_user_id') === (string) $candidate->id)>{{ user_display_name($candidate, 'pembimbing_dalam') }}</option>
                            @endif
                        @endforeach
                    </select>
                </label>
                @if($slot === 'chair')<p class="text-slate-600 sm:col-span-2">Pergantian ketua hanya untuk sesi ini. Penugasan pembimbing PKPA mahasiswa tetap.</p>@endif
            @endif
            <label class="font-semibold sm:col-span-2">Alasan pergantian<textarea name="reason" required minlength="5" maxlength="1000" rows="2" class="si-input mt-1 block w-full">{{ $replacementOld('reason') }}</textarea></label>
            <details class="border-l-4 border-amber-400 pl-3 sm:col-span-2" @if($replacementOld('allow_conflict')) open @endif>
                <summary class="cursor-pointer font-semibold text-amber-900">Pengecualian bentrok untuk perpindahan aktual</summary>
                <label class="mt-3 flex items-start gap-2"><input type="checkbox" name="allow_conflict" value="1" @checked($replacementOld('allow_conflict')) class="mt-1" data-conflict-override> <span>Izinkan pengecualian hanya untuk penggantian ini.</span></label>
                <div data-conflict-fields class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label class="font-semibold sm:col-span-2">Sidang asal yang ditinggalkan
                        <select name="conflict_session_id" class="si-input mt-1 block min-h-11 w-full">
                            <option value="">Pilih sesi asal</option>
                            @foreach(($replacementConflictSessions ?? collect()) as $otherSession)
                                <option value="{{ $otherSession->id }}" @selected((string) $replacementOld('conflict_session_id') === (string) $otherSession->id)>{{ $otherSession->externalScore->student_name_snapshot }} / {{ $otherSession->starts_at->format('d/m/Y H:i') }} - {{ $otherSession->ends_at->format('H:i') }} / {{ $otherSession->roomLabel() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="font-semibold">Keluar dari sidang asal (WIB)<input type="datetime-local" name="actual_departure" value="{{ $replacementOld('actual_departure') }}" class="si-input mt-1 block min-h-11 w-full"></label>
                    <label class="font-semibold">Masuk ke sidang ini (WIB)<input type="datetime-local" name="actual_arrival" value="{{ $replacementOld('actual_arrival') }}" class="si-input mt-1 block min-h-11 w-full"></label>
                    <label class="font-semibold sm:col-span-2">Alasan pengecualian<textarea name="conflict_reason" minlength="10" maxlength="1000" rows="2" class="si-input mt-1 block w-full">{{ $replacementOld('conflict_reason') }}</textarea></label>
                </div>
                <p class="mt-2 text-xs text-amber-900">Jadwal asli tetap. Persetujuan dan waktu aktual dicatat dalam riwayat; pemeriksaan bentrok penjadwalan tetap berlaku.</p>
            </details>
            <label class="flex items-start gap-2 sm:col-span-2"><input type="checkbox" name="confirm" value="1" required class="mt-1"> <span>Saya menyetujui pengganti untuk sesi ini. Akses penilai lama pada sesi ini dicabut; surat terdampak perlu disahkan ulang.</span></label>
            <div class="sm:col-span-2"><button class="min-h-11 rounded-md bg-cyan-700 px-4 font-semibold text-white">Simpan Penggantian</button></div>
        </form>
    </details>
@endif
@once
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-replacement-form]').forEach(form => {
        const override = form.querySelector('[data-conflict-override]');
        const conflictFields = form.querySelector('[data-conflict-fields]');
        if (override && conflictFields) {
            const updateConflict = () => {
                conflictFields.classList.toggle('hidden', !override.checked);
                conflictFields.querySelectorAll('input, select, textarea').forEach(input => {
                    input.disabled = !override.checked;
                    input.required = override.checked;
                });
            };
            override.addEventListener('change', updateConflict);
            updateConflict();
        }
        const select = form.querySelector('[name="replacement_link_id"]');
        const fields = form.querySelector('[data-new-external]');
        if (!select || !fields) return;
        const update = () => {
            const existing = select.value !== '';
            fields.classList.toggle('hidden', existing);
            fields.querySelectorAll('input').forEach(input => {
                input.disabled = existing;
                input.required = !existing;
            });
        };
        select.addEventListener('change', update);
        update();
    });
});
</script>
@endonce
