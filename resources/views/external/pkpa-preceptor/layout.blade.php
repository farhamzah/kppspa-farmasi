<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>Penilaian Preseptor - MY PKPA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
            <a href="{{ route('external-preceptor.index') }}" class="flex min-w-0 items-center gap-3 font-bold">
                <img src="{{ asset('images/logo-fakultas-farmasi-ubp.png') }}" alt="" class="size-10 shrink-0 object-contain">
                <span>MY PKPA <span class="block text-xs font-medium text-slate-600">Penilaian Preseptor</span></span>
            </a>
            <form method="POST" action="{{ route('external-preceptor.leave') }}">@csrf<button class="min-h-10 rounded-md border border-slate-300 px-3 text-sm font-semibold">Keluar</button></form>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-5 sm:px-6">
        @if(session('status'))<p role="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm font-semibold text-emerald-900">{{ session('status') }}</p>@endif
        @if($errors->any())<p role="alert" class="mb-4 rounded-lg bg-rose-50 p-3 text-sm font-semibold text-rose-900">{{ $errors->first() }}</p>@endif
        @yield('content')
    </main>
</body>
</html>
