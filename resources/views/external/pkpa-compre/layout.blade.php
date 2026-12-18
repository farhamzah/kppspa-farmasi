<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>@yield('title', 'Penilaian Komprehensif') - MY PKPA</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white font-sans text-slate-900">
    <header class="border-b border-slate-200">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <a href="{{ route('pkpa-compre.external.index') }}" class="flex items-center gap-3"><img src="{{ asset('images/logo-fakultas-farmasi-ubp.png') }}" width="44" height="44" alt="Farmasi UBP" class="h-11 w-11 object-contain"><span class="font-bold">MY PKPA<span class="block text-xs font-normal text-slate-500">Sidang Komprehensif</span></span></a>
            <form method="POST" action="{{ route('pkpa-compre.external.close') }}">@csrf<button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Selesai</button></form>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-6 sm:px-6">
        @if(session('status'))<div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm font-semibold text-emerald-800">{{ session('status') }}</div>@endif
        @if($errors->any())<div role="alert" class="mb-5 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </main>
</body>
</html>
