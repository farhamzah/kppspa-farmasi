@extends('layouts.app')
@section('title', 'Catat Penilaian PKPA')
@section('page_title', 'Catat Penilaian PKPA')
@section('content')
    @php($fromPreceptor = request('from') === 'preceptor')
    <div class="mx-auto mb-4 max-w-6xl">
        <a href="{{ route($fromPreceptor ? 'management.pkpa-preceptor.index' : 'management.pkpa-assessments.index', request()->only('program_id', 'domain_id', 'q', 'page')) }}" class="text-sm font-semibold text-cyan-800">{{ $fromPreceptor ? 'Kembali ke Rekap Preseptor' : 'Kembali ke Nilai Wahana' }}</a>
    </div>
    @include('management.pkpa-assessments.score-fields')
@endsection
