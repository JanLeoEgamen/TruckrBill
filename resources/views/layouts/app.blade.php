<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Signed-in pages only: where a tab goes when its session is gone (resources/js/ui/session-guard.js). --}}
        @auth
            <meta name="login-url" content="{{ route('login') }}">
        @endauth
        {{-- The build of the assets this page came with: a soft navigation (ui/soft-nav.js) that finds
             another one after a deploy does a normal page load instead. Empty under `npm run dev`. --}}
        <meta name="asset-hash" content="{{ \Illuminate\Support\Facades\Vite::manifestHash() }}">

        <title>{{ \App\Models\Setting::appName() }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- jQuery is no longer needed: DataTables 3 and its styles are bundled
             through Vite in resources/js/app.js. -->

        @include('layouts.theme-script')

        {{-- The menu shows its names unless this browser collapsed it (ui/nav-indicator.js). Set before the
             first paint, so the page does not jump. --}}
        <script>
            try {
                if (localStorage.getItem('truckrbill.sidebar.collapsed') === '1') {
                    document.documentElement.classList.add('truckrbill-sidebar-collapsed');
                }
            } catch (error) {
                // localStorage can throw (private mode): the menu stays open.
            }
        </script>

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-gray-50 font-sans antialiased dark:bg-gray-900">
        {{--
            One Alpine root for the whole shell: Alpine only binds handlers inside an `x-data`
            tree, and some of the shell's buttons (the page guide's "?") declare none of their own.
        --}}
        <div class="min-h-screen" x-data="{}">
            @include('layouts.navigation')

            {{--
                pt-16 clears the fixed mobile top bar. From lg the left padding is the room of the
                sidebar (resources/css/app.css).
            --}}
            <div class="app-content pt-16 lg:pt-0">
                {{--
                    Desktop top row, on the page's own background: the page search at the page's left edge,
                    and the theme switch, the notification bell and the account menu at its right. On a phone
                    the logo and the account menu are in the fixed top bar (layouts/navigation).
                    z-30 keeps it under every drawer, modal and the sidebar.
                --}}
                <div class="sticky top-0 z-30 hidden bg-gray-50/85 backdrop-blur lg:block dark:bg-gray-900/85">
                    <div class="shell-width mx-auto flex h-20 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                        <div class="w-full max-w-sm">
                            @can('view quick-links')
                                <x-ui.quick-links id="desktop" />
                            @endcan
                        </div>

                        <x-ui.account-bar id="desktop" />
                    </div>
                </div>

                @can('view quick-links')
                    <x-ui.quick-links id="phone" class="px-4 pb-1 pt-3 sm:px-6 lg:hidden" />
                @endcan

                {{--
                    The part a soft navigation swaps (resources/js/ui/soft-nav.js): everything that
                    belongs to the page, nothing of the shell. Keep it free of <script> tags.
                    data-soft-nav: every link and form in it works without a page reload.
                --}}
                <div id="page-root" data-soft-nav>
                    <!-- Page Heading -->
                    @isset($header)
                        {{-- No bar: the title sits straight on the paper, like the pages it introduces. --}}
                        <header>
                            {{-- A narrow page centres its heading in a box of its content's width, so the two line up. --}}
                            <div class="shell-width max-w-7xl mx-auto px-4 pt-5 sm:px-6 lg:px-8 lg:pt-1">
                                {{ $header }}
                            </div>
                        </header>
                    @endisset

                    <!-- Page Content -->
                    <main>
                        {{ $slot }}
                    </main>
                </div>
            </div>

            @include('components.ui.notification')
        </div>

        <x-ui.image-viewer />

        {{-- One-time "get your updates in Google Chat" prompt after a Google sign-in (only when it applies). --}}
        <x-google-chat-prompt />

        {{-- Page level scripts (the module views use @push('scripts')). --}}
        @stack('scripts')
    </body>
</html>
