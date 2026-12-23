<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="session-user-id" content="{{ auth()->id() }}" data-role="{{ auth()->user()->role }}">
    @if (session('success'))
        <meta name="admin-flash-success" content="{{ session('success') }}">
    @endif
    <title>@yield('title', 'Admin Internal') · Start Work</title>
    <link rel="icon" type="image/png" href="{{ asset('images/asset/Logo Start Work favicon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/admin.js'])
</head>
<body class="admin-shell admin-internal-shell antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[70] focus:bg-white focus:p-3">Lewati navigasi</a>
    <div x-data="{ menuOpen: false }" class="min-h-screen lg:flex">
        <div x-cloak x-show="menuOpen" x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/60 lg:hidden" @click="menuOpen = false" aria-hidden="true"></div>
        <x-admin.navigation />
        <div class="min-w-0 flex-1 flex flex-col min-h-screen">
            <x-admin.topbar />
            <main id="main-content" class="flex-1 flex flex-col p-0 lg:p-2 lg:pl-0">
                <div class="admin-sheet flex-1 min-h-[calc(100vh-4rem)] lg:min-h-[calc(100vh-5rem)] px-4 pb-12 pt-7 sm:px-6 lg:px-8 lg:pt-8">
                    @yield('content')
                </div>
            </main>
        </div>
    </div>
    <div id="admin-feedback" aria-live="polite" class="fixed bottom-4 right-4 z-[70] hidden max-w-sm items-center gap-3 rounded-lg border bg-white px-4 py-3 text-sm shadow-lg sm:bottom-6 sm:right-6">
        <span data-toast-icon aria-hidden="true" class="grid h-6 w-6 shrink-0 place-items-center rounded-full font-bold"></span>
        <span data-toast-message></span>
    </div>
</body>
</html>
