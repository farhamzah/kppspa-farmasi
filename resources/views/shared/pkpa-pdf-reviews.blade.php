@foreach($portfolio->reviews->whereIn('action', ['approve', 'revision_requested', 'reopen'])->sortByDesc('id') as $review)
    @if($loop->first)<h3 class="border-t border-slate-200 pt-4 font-semibold">Riwayat pemeriksaan</h3>@endif
    <div class="border-l-4 pl-3 text-sm {{ $review->action === 'approve' ? 'border-emerald-500' : 'border-amber-400' }}">
        <p class="font-semibold">{{ ['approve' => 'Disetujui', 'revision_requested' => 'Permintaan revisi', 'reopen' => 'Dibuka kembali'][$review->action] }}</p>
        <p class="text-xs text-slate-500">{{ $review->reviewed_at?->translatedFormat('d M Y, H:i') }}</p>
        @if(filled($review->comments))<p class="mt-1 whitespace-pre-line break-words text-slate-800">{{ $review->comments }}</p>@endif
    </div>
@endforeach
