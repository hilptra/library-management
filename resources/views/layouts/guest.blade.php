<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>@yield('title', 'City Library - Perpustakaan Kota')</title>
    <script>
        if (localStorage.getItem('theme') === 'dark' || (!localStorage.getItem('theme') && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-[#ebf4ef] text-slate-800 antialiased min-h-screen flex flex-col justify-between selection:bg-emerald-200 selection:text-emerald-900">

    {{-- Header / Navbar --}}
    <header class="sticky top-0 z-50 bg-[#ebf4ef]/90 backdrop-blur-md border-b border-emerald-100/60 px-6 lg:px-12 py-3.5 transition-all">
        <div class="max-w-7xl mx-auto flex items-center justify-between">

            {{-- Logo --}}
            <a href="{{ route('home') }}" class="flex items-center gap-2 group">
                <span class="text-xl sm:text-2xl font-extrabold text-[#1b5e37] tracking-tight group-hover:text-[#144729] transition-colors">
                    City Library
                </span>
            </a>

            {{-- Actions --}}
            <div class="flex items-center gap-3">
                <button type="button"
                    x-data="{ dark: document.documentElement.classList.contains('dark') }"
                    @theme-changed.window="dark = $event.detail.dark"
                    @click="window.toggleTheme()"
                    class="w-8 h-8 rounded-full border border-slate-200 bg-white text-slate-500 hover:text-[#1b5e37] hover:border-emerald-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 flex items-center justify-center transition-colors"
                    :title="dark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'"
                    aria-label="Toggle Dark Mode">
                    <svg x-show="!dark" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                    </svg>
                    <svg x-show="dark" x-cloak class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                </button>
                <a href="{{ route('login') }}" class="px-4 py-2 text-xs font-semibold text-slate-700 hover:text-[#1b5e37] transition-colors hidden sm:inline-block">
                    Masuk
                </a>
                <a href="{{ route('register') }}"
                    class="px-5 py-2 bg-[#2d7a4c] hover:bg-[#23633d] text-white rounded-full text-xs font-bold shadow-xs transition-all">
                    Daftar
                </a>
            </div>
        </div>
    </header>

    {{-- Main Content: centered for auth forms --}}
    <main class="flex-1 flex items-center justify-center p-6">
        @yield('content')
    </main>

    {{-- Footer --}}
    <footer class="py-4 text-center text-xs text-slate-400">
        &copy; {{ date('Y') }} City Library. All rights reserved.
    </footer>

</body>

</html>