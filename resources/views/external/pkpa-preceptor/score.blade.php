@extends('external.pkpa-preceptor.layout')
@section('content')
    <a class="text-sm font-semibold text-cyan-800 hover:underline" href="{{ route('external-preceptor.index') }}">Kembali ke Mahasiswa Bimbingan</a>
    @include('external.pkpa-preceptor.score-fields')
@endsection
