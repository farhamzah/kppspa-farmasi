@extends('layouts.app')
@section('title', 'Rubrik Sidang Komprehensif')
@section('content')
    @if($errors->any())
        <div role="alert" class="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-rose-800">{{ $errors->first() }}</div>
    @endif
    <div class="mx-auto max-w-5xl bg-white p-4 sm:p-6">
        @include('shared.pkpa-compre-score')
    </div>
@endsection
