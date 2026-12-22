@php($basicModeReason = app(\App\Services\Ai\AiGateway::class)->basicModeReason())
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body x-data="{ menu: false }" @keydown.escape.window="menu = false">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Skip to content</a>

    <div x-cloak x-show="menu" @click="menu = false" class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>
    <aside class="on-dark fixed inset-y-0 left-0 z-40 flex w-60 flex-col overflow-y-auto bg-navy text-slate-200 transition-transform max-lg:invisible max-lg:-translate-x-full" :class="menu && 'max-lg:visible! max-lg:translate-x-0!'" aria-label="Main menu">
        <a href="{{ route('dashboard') }}" class="block px-6 py-5"><x-brand /></a>
        <nav class="flex-1 space-y-1 px-3">
            @foreach ([
                ['dashboard', 'Dashboard', 'home', 'view cvs'], ['upload', 'Upload CVs', 'upload', 'upload cvs'], ['search', 'Search', 'search', 'view cvs'],
                ['candidates', 'Candidates', 'people', 'view cvs'], ['jobs', 'Jobs and shortlists', 'list', 'view cvs'], ['review', 'Needs review', 'alert', 'view cvs'], ['settings', 'Settings', 'cog', 'manage settings'],
            ] as [$route, $label, $icon, $permission])
                @can($permission)
                    @php($on = request()->routeIs($route) || ($route === 'candidates' && request()->routeIs('candidate')) || ($route === 'jobs' && request()->routeIs('job')) || ($route === 'upload' && request()->routeIs('import')))
                    <a href="{{ route($route) }}" @class(['flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium', 'bg-white text-navy' => $on, 'hover:bg-navy-light hover:text-white' => ! $on]) @if ($on) aria-current="page" @endif><x-icon :name="$icon" />{{ $label }}</a>
                @endcan
            @endforeach
        </nav>
        <div class="space-y-1 border-t border-white/15 px-3 py-4 text-sm">
            <div class="flex items-center gap-2 px-3 py-1.5 whitespace-nowrap"><x-icon name="help" />Guide:
                <a class="underline underline-offset-2 hover:text-white" href="{{ route('help', 'english') }}" target="_blank">English</a>
                <a class="underline underline-offset-2 hover:text-white" href="{{ route('help', 'roman-urdu') }}" target="_blank">Roman Urdu</a>
            </div>
        </div>
    </aside>

    <div class="lg:pl-60">
        <header class="flex h-14 items-center gap-3 border-b border-slate-200 bg-white px-4 lg:px-8">
            <button type="button" class="btn btn-sm lg:hidden" @click="menu = true" aria-label="Open menu"><x-icon name="menu" /></button>
            <div class="ml-auto flex items-center gap-4 text-sm">
                <livewire:notification-bell />
                <a href="{{ route('account') }}" class="link">{{ auth()->user()->name }}</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-sm">Sign out</button></form>
            </div>
        </header>
        @if ($basicModeReason)
            <div class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900 lg:px-8" role="status"><strong>Basic mode.</strong> {{ $basicModeReason }} CVs are read with keywords and patterns, so please check details more carefully.</div>
        @endif
        <main id="main" class="mx-auto max-w-7xl space-y-6 p-4 lg:p-8" tabindex="-1">
            @if (session('status'))
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900" role="status">{{ session('status') }}</div>
            @endif
            {{ $slot }}
        </main>
    </div>

    <div x-data="{ text: '', timer: null }" @toast.window="text = $event.detail.text; clearTimeout(timer); timer = setTimeout(() => text = '', 6000)" class="fixed bottom-5 right-5 z-50 max-w-sm" role="status" aria-live="polite">
        <div x-cloak x-show="text" x-text="text" class="rounded-lg bg-navy px-4 py-3 text-sm text-white"></div>
    </div>
    @livewireScripts
</body>
</html>
