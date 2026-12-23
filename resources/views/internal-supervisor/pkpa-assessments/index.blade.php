@extends('layouts.app')

@section('title', 'Penilaian PKPA')

@section('content')
@include('shared.pkpa-assessment-queue', ['title' => 'Penilaian Pembimbing Dalam', 'routePrefix' => 'internal-supervisor'])
@endsection
