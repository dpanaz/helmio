<!DOCTYPE html>
<html
    lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    class="h-full bg-slate-950"
>
<head>
    <meta charset="utf-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    >

    <meta
        name="csrf-token"
        content="{{ csrf_token() }}"
    >

    <meta
        name="theme-color"
        content="#0F172A"
    >

    <meta
        name="application-name"
        content="Helmio"
    >

    <meta
        name="description"
        content="Monitor your investments. Audit your advisor. Protect your future."
    >

    <meta
        name="mobile-web-app-capable"
        content="yes"
    >

    <meta
        name="apple-mobile-web-app-capable"
        content="yes"
    >

    <meta
        name="apple-mobile-web-app-title"
        content="Helmio"
    >

    <meta
        name="apple-mobile-web-app-status-bar-style"
        content="black-translucent"
    >

    <meta
        name="format-detection"
        content="telephone=no"
    >

    <title>
        {{ config('app.name', 'Helmio') }}
    </title>

    {{-- PWA Manifest --}}
    <link
        rel="manifest"
        href="{{ asset('manifest.webmanifest') }}"
    >

    {{-- App Icons --}}
    <link
        rel="icon"
        type="image/png"
        sizes="192x192"
        href="{{ asset('icons/icon-192.png') }}"
    >

    <link
        rel="icon"
        type="image/png"
        sizes="512x512"
        href="{{ asset('icons/icon-512.png') }}"
    >

    <link
        rel="apple-touch-icon"
        sizes="180x180"
        href="{{ asset('apple-touch-icon.png') }}"
    >

    <link
        rel="shortcut icon"
        href="{{ asset('favicon.ico') }}"
    >

    {{-- Fonts --}}
    <link
        rel="preconnect"
        href="https://fonts.bunny.net"
    >

    <link
        href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap"
        rel="stylesheet"
    >

    {{-- Application Assets --}}
    <meta name="helmio-auth" content="{{ auth()->check() ? '1' : '0' }}">

    @vite([
        'resources/css/app.css',
        'resources/js/app.js',
    ])

    @php
        $onboardingFocused = auth()->check()
            && ! auth()->user()->isStaff()
            && ! app(\App\Http\Controllers\OnboardingController::class)->isComplete(auth()->user());
    @endphp
</head>

<body
    class="min-h-full bg-slate-950 font-sans text-slate-100 antialiased"
>
    <div class="min-h-screen bg-slate-950">

        {{-- ========================================================= --}}
        {{-- NAVIGATION --}}
        {{-- ========================================================= --}}

        @if ($onboardingFocused)
            @include('layouts.onboarding-nav')
        @else
            @include('layouts.navigation')
        @endif


        {{-- ========================================================= --}}
        {{-- DESKTOP APP CONTENT WRAPPER --}}
        {{-- ========================================================= --}}
        {{--
            The desktop sidebar is fixed at 16rem / 256px.

            All application content gets the matching lg:pl-64 offset
            here instead of individual pages having to account for it.

            Mobile remains full width because the offset only applies
            at the lg breakpoint.
        --}}

        <div class="min-w-0 {{ $onboardingFocused ? '' : 'lg:pl-64' }}">
            <x-onboarding-notice />

            @if ($customerPreviewActive ?? false)
                <div class="sticky top-0 z-[90] border-b border-amber-300 bg-amber-400 px-4 py-3 text-slate-950 shadow-lg">
                    <div class="mx-auto flex max-w-[1500px] flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <strong class="text-sm">Read-only customer view</strong>
                            <span class="ml-2 text-sm">
                                You are viewing Helmio as {{ $customerPreviewCustomer->name }}
                                ({{ $customerPreviewCustomer->email }}). Every page is audited.
                            </span>
                        </div>
                        <form method="POST" action="{{ route('admin.customer-preview.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <button class="rounded-lg bg-slate-950 px-4 py-2 text-xs font-bold uppercase tracking-wider text-white">
                                Exit customer view
                            </button>
                        </form>
                    </div>
                </div>
            @endif

            {{-- ===================================================== --}}
            {{-- OPTIONAL PAGE HEADER --}}
            {{-- ===================================================== --}}
            {{--
                Only render the header when the page actually provides
                meaningful header content.

                This prevents an empty Breeze header from creating an
                unnecessary strip above Helmio pages.
            --}}

            @if (
                isset($header)
                && trim(strip_tags((string) $header)) !== ''
            )
                <header
                    class="border-b border-slate-800 bg-slate-950"
                >
                    <div
                        class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8"
                    >
                        {{ $header }}
                    </div>
                </header>
            @endif


            {{-- ===================================================== --}}
            {{-- PAGE CONTENT --}}
            {{-- ===================================================== --}}

            <main
                class="min-h-[calc(100vh-5rem)] min-w-0 bg-slate-950 {{ $onboardingFocused ? '' : 'pb-20 sm:pb-0' }}"
            >
                {{ $slot }}
            </main>

        </div>

    </div>


    {{-- ============================================================= --}}
    {{-- JAVASCRIPT FALLBACK --}}
    {{-- ============================================================= --}}

    <noscript>
        <div
            class="fixed inset-x-0 bottom-0 z-[100] border-t border-amber-300 bg-amber-50 px-4 py-3 text-center text-sm font-medium text-amber-900 lg:left-64"
        >
            Helmio requires JavaScript for account synchronization
            and interactive analytics.
        </div>
    </noscript>


    {{-- ============================================================= --}}
    {{-- PWA INSTALL PROMPT --}}
    {{-- ============================================================= --}}

    @unless ($onboardingFocused)
        <x-pwa-install-prompt />
    @endunless

</body>
</html>