@extends('layouts.app')
@section('title', 'Jadwal Komprehensif Tahap I')
@section('content')
@php($domains = \App\Support\PkpaComprePolicy::DOMAINS)
<div class="space-y-6">
    <a class="font-semibold text-cyan-800" href="{{ route('management.pkpa-compre.index', request()->only('program_id')) }}">Kembali ke Penguji Eksternal</a>
    @if($errors->any())<div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>@endif
    <section class="bg-white p-4 sm:p-6">
        <h2 class="mb-4 text-lg font-bold">Jadwal dan Rekap</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-100"><tr><th class="p-3">Mahasiswa</th><th class="p-3">Waktu (WIB)</th><th class="p-3">Nilai final</th><th class="p-3">Rekap 60/40</th><th class="p-3">Tindakan</th></tr></thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($sessions as $session)
                        @php($summary = \App\Support\PkpaComprePolicy::summary($session))
                        <tr>
                            <td class="p-3">{{ $session->externalScore->student_name_snapshot }}</td>
                            <td class="p-3">{{ $session->starts_at->format('d/m/Y H:i') }} - {{ $session->ends_at->format('H:i') }}</td>
                            <td class="p-3">{{ $session->internalScores->where('status', 'submitted')->count() + (int) ($session->externalScore->status === 'submitted') }} / 4</td>
                            <td class="p-3">{{ $summary ? number_format($summary['numeric'], 2, ',', '.').' / '.$summary['letter'] : 'Belum lengkap' }}</td>
                            <td class="p-3"><a class="font-bold text-cyan-800" href="{{ route('management.pkpa-compre.sessions.show', $session) }}">Buka</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-3 text-slate-600">Belum ada jadwal.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $sessions->links() }}
    </section>
    <section class="bg-white p-4 sm:p-6">
        <h2 class="mb-1 text-lg font-bold">Jadwalkan Sidang Tahap I</h2>
        <p class="mb-4 text-sm text-slate-600">Ruang Sidang Gedung B / 90 menit</p>
        @if($externalScores->isEmpty())
            <p class="text-sm text-slate-600">Belum ada penugasan penguji eksternal yang dapat dijadwalkan.</p>
        @else
            <form method="POST" action="{{ route('management.pkpa-compre.sessions.store') }}" class="space-y-4">
                @csrf
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="min-w-0 text-sm font-semibold">Mahasiswa dan penguji eksternal
                        <select name="external_score_id" required class="si-input">
                            <option value="">Pilih penugasan eksternal</option>
                            @foreach($externalScores as $score)<option value="{{ $score->id }}" @selected(old('external_score_id') == $score->id)>{{ $score->student_name_snapshot }} ({{ $score->student_number_snapshot }}) / {{ $score->examinerLink->examiner_name }} / {{ $score->examinerLink->exam_date->format('d/m/Y') }}</option>@endforeach
                        </select>
                    </label>
                    <label class="min-w-0 text-sm font-semibold">Wahana penguji eksternal
                        <select id="external-domain" name="external_domain" required class="si-input">
                            <option value="">Pilih wahana</option>
                            @foreach($domains as $code => $label)<option value="{{ $code }}" @selected(old('external_domain') === $code)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    @foreach(['internal_one' => 'Penguji internal 1', 'internal_two' => 'Penguji internal 2', 'chair' => 'Ketua Sidang / Pembimbing'] as $field => $label)
                        <label class="min-w-0 text-sm font-semibold">{{ $label }} <span class="text-cyan-800" id="{{ $field }}-domain"></span>
                            <select name="{{ $field }}" required class="si-input">
                                <option value="">Pilih dosen</option>
                                @foreach($assessors as $assessor)<option value="{{ $assessor->id }}" @selected(old($field) == $assessor->id)>{{ user_display_name($assessor, 'pembimbing_dalam') }}</option>@endforeach
                            </select>
                        </label>
                    @endforeach
                    <label class="text-sm font-semibold">Mulai sidang (WIB)<input class="si-input" required type="datetime-local" name="starts_at" value="{{ old('starts_at') }}"></label>
                    <label class="text-sm font-semibold">Kode ruang Gedung B (untuk sesi paralel)<input class="si-input" name="room_number" maxlength="20" pattern="[A-Za-z0-9_-]+" value="{{ old('room_number') }}"></label>
                </div>
                <fieldset class="space-y-2 border-t border-slate-200 pt-4">
                    <legend class="pr-2 text-sm font-bold">Verifikasi Syarat Sidang</legend>
                    @foreach(\App\Support\PkpaComprePolicy::CHECKS as $key => $label)
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="checks[{{ $key }}]" value="1" @checked(old('checks.'.$key)) required class="mt-1 shrink-0 accent-cyan-700">{{ $label }}</label>
                    @endforeach
                </fieldset>
                <button class="rounded-lg bg-cyan-700 px-4 py-2 font-bold text-white">Simpan Jadwal</button>
            </form>
            <script>
                const externalDomain = document.getElementById('external-domain');
                const domains = @js($domains);
                function updatePanel() {
                    const remaining = Object.keys(domains).filter(code => code !== externalDomain.value);
                    ['internal_one', 'internal_two'].forEach((field, index) => {
                        document.getElementById(field + '-domain').textContent = externalDomain.value ? '/ ' + domains[remaining[index]] : '';
                    });
                }
                externalDomain.addEventListener('change', updatePanel);
                updatePanel();
            </script>
        @endif
    </section>
</div>
@endsection
