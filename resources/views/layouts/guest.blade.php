<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? strip_tags($title).' · ' : '' }}{{ $appBrand['name'] }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <x-theme-script />

        <style>[x-cloak] { display: none !important; }</style>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white font-['Inter',ui-sans-serif,system-ui,sans-serif] text-slate-900 antialiased sm:bg-slate-50 dark:bg-slate-950 dark:text-slate-100">
        {{-- Background gradient untuk mobile (hanya tampil di <sm) --}}
        <div class="fixed inset-0 bg-gradient-to-br from-blue-50 via-white to-slate-50 sm:hidden dark:from-slate-900 dark:via-slate-950 dark:to-blue-950" aria-hidden="true"></div>
        
        <div class="flex min-h-[100dvh]">
            @php
                // Pilihan ilustrasi panel kiri: "login" atau "auth" (default).
                $illustration = $attributes->get('illustration') === 'login' ? 'login' : 'auth';

                $illustrationData = [
                    'login' => [
                        'src' => asset('images/auth/login.svg'),
                        'alt' => 'Ilustrasi layar masuk '.$appBrand['name'].' dengan grafik dan laporan perusahaan',
                        'caption' => 'Kelola operasional, transaksi, dan laporan dalam satu sistem.',
                    ],
                    'auth' => [
                        'src' => asset('images/auth/auth.svg'),
                        'alt' => 'Ilustrasi keamanan akun '.$appBrand['name'].' dengan kunci',
                        'caption' => 'Akses akun Anda tetap aman dan terkendali.',
                    ],
                ][$illustration];
            @endphp

            {{-- Panel ilustrasi (desktop) --}}
            <aside class="hidden bg-slate-100 dark:bg-slate-900 lg:flex lg:w-5/12 lg:flex-col lg:justify-between lg:px-12 lg:py-10 xl:w-1/2 xl:px-16">
                {{-- Identitas: logo/inisial + nama aplikasi, nama perusahaan di bawahnya --}}
                <div class="flex min-w-0 items-center gap-3">
                    <x-app-mark />
                    <div class="min-w-0 leading-tight">
                        <p class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $appBrand['name'] }}</p>
                        <p class="truncate text-xs tracking-wide text-slate-600 dark:text-slate-400">{{ $appBrand['company'] }}</p>
                    </div>
                </div>

                <div class="flex flex-col items-center py-10">
                    <img src="{{ $illustrationData['src'] }}"
                         alt="{{ $illustrationData['alt'] }}"
                         width="480" height="400"
                         class="h-auto w-full max-w-[420px] object-contain dark:brightness-[.85]">
                    <p class="mt-8 max-w-sm text-center text-base leading-relaxed text-slate-600 dark:text-slate-400">
                        {{ $illustrationData['caption'] }}
                    </p>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400">&copy; {{ date('Y') }} {{ $appBrand['company'] }}. Hak cipta dilindungi.</p>
            </aside>

            {{-- Area form --}}
            <main class="relative flex flex-1 flex-col">
                {{-- Pilihan tema: baris atas di mobile (di dalam card), pojok kanan atas di desktop --}}
                <div class="hidden justify-end px-6 pt-4 sm:flex lg:absolute lg:right-0 lg:top-0 lg:px-8 lg:pt-6">
                    <x-theme-toggle />
                </div>

                {{-- Mobile: Background dengan logo di atas, card di bawah --}}
                <div class="flex flex-1 flex-col sm:hidden">
                    {{-- Logo & brand di tengah atas --}}
                    <div class="flex flex-1 items-center justify-center px-6 pb-8 pt-12">
                        <div class="relative z-10 text-center">
                            <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-white shadow-lg dark:bg-slate-900">
                                <x-app-mark class="!h-10 !w-10" />
                            </div>
                            <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">{{ $appBrand['name'] }}</h1>
                            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $appBrand['company'] }}</p>
                        </div>
                    </div>

                    {{-- Card login: slide up dari bawah --}}
                    <div class="relative z-10 rounded-t-[32px] bg-white px-6 pb-8 pt-8 shadow-[0_-4px_24px_-4px_rgba(0,0,0,0.08)] dark:bg-slate-900 dark:shadow-[0_-4px_24px_-4px_rgba(0,0,0,0.3)]"
                         style="animation: slideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1);">
                        {{-- Theme toggle di dalam card mobile --}}
                        <div class="mb-6 flex justify-end">
                            <x-theme-toggle />
                        </div>

                        @isset($title)
                            <h2 class="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">{{ $title }}</h2>
                        @endisset

                        @isset($mobileSubtitle)
                            <p {{ $mobileSubtitle->attributes->merge(['class' => 'mt-2 text-sm text-slate-500 dark:text-slate-400']) }}>{{ $mobileSubtitle }}</p>
                        @endisset

                        <div class="{{ isset($title) || isset($subtitle) ? 'mt-6' : '' }}">
                            {{ $slot }}
                        </div>

                        <footer class="mt-8 text-center text-xs text-slate-400 dark:text-slate-500">
                            &copy; {{ date('Y') }} {{ $appBrand['company'] }}
                        </footer>
                    </div>
                </div>

                {{-- Desktop/Tablet: Layout centered seperti sekarang --}}
                <div class="hidden flex-1 items-center justify-center px-6 py-8 sm:flex lg:px-8 lg:py-16">
                    <div class="w-full max-w-[400px]">
                        {{-- Identitas (tablet) --}}
                        <div class="mb-6 flex min-w-0 items-center gap-3 lg:hidden">
                            <x-app-mark />
                            <p class="min-w-0 truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $appBrand['name'] }}</p>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-white p-8 shadow-sm dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
                            @isset($title)
                                <h2 class="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">{{ $title }}</h2>
                            @endisset

                            @isset($subtitle)
                                <p class="mt-2 text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ $subtitle }}</p>
                            @endisset

                            <div class="{{ isset($title) || isset($subtitle) ? 'mt-6 lg:mt-8' : '' }}">
                                {{ $slot }}
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
        @stack('scripts')
</body>
</html>
