@php
    $ai = app(\App\Services\Ai\AiGateway::class);
    $basicModeReason = $ai->basicModeReason();
    // A key that stopped working needs attention at once. Simply having no key does not.
    $aiStopped = $basicModeReason && \App\Support\AiKey::get() && \App\Models\Setting::read('ai_enabled');
    $toReview = \App\Models\CvFile::whereIn('status', ['needs_review', 'failed'])->count();
    $me = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script nonce="{{ Vite::cspNonce() }}">if (localStorage.getItem('rail')) document.documentElement.classList.add('rail')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body x-data="{ menu: false }" @if (config('cv.idle_minutes') > 0 && ! request()->hasCookie(auth()->guard()->getRecallerName())) data-idle="{{ config('cv.idle_minutes') }}" @endif @keydown.escape.window="menu = false">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Skip to content</a>

    <div x-cloak x-show="menu" x-transition.opacity.duration.150ms @click="menu = false" class="fixed inset-0 z-30 bg-navy/50 lg:hidden"></div>
    <aside class="side on-dark fixed inset-y-0 left-0 z-40 flex w-64 flex-col overflow-x-hidden overflow-y-auto bg-ink text-slate-300 transition-transform max-lg:invisible max-lg:-translate-x-full motion-reduce:transition-none" :class="menu && 'max-lg:visible! max-lg:translate-x-0!'" aria-label="Main menu">
        <div class="side-row flex h-16 shrink-0 items-center px-5"><a href="{{ route('dashboard') }}" class="rounded-lg" aria-label="CV Screening, dashboard"><x-brand on-dark /></a>
            <button type="button" class="ml-auto rounded-lg p-2 hover:bg-white/10 hover:text-white lg:hidden" @click="menu = false" aria-label="Close menu"><x-icon name="x" /></button></div>
        <nav class="flex-1 px-3 pb-4">
            @foreach ([
                'Hiring' => [['dashboard', 'Dashboard', 'home', 'view cvs'], ['upload', 'Upload CVs', 'upload', 'upload cvs'], ['search', 'Search', 'search', 'view cvs'], ['candidates', 'Candidates', 'people', 'view cvs'], ['jobs', 'Jobs and shortlists', 'list', 'view cvs']],
                'Manage' => [['review', 'Needs review', 'alert', 'view cvs'], ['settings', 'Settings', 'cog', 'manage settings']],
            ] as $group => $links)
                <p class="nav-title">{{ $group }}</p>
                <div class="space-y-1">
                    @foreach ($links as [$route, $label, $icon, $permission])
                        @can($permission)
                            @php($on = request()->routeIs($route) || ($route === 'candidates' && request()->routeIs('candidate')) || ($route === 'jobs' && request()->routeIs('job')) || ($route === 'upload' && request()->routeIs('import')))
                            <a href="{{ route($route) }}" title="{{ $label }}" @class(['nav-link', 'nav-on' => $on]) @if ($on) aria-current="page" @endif><x-icon :name="$icon" /><span class="side-text">{{ $label }}</span>
                                @if ($route === 'review' && $toReview)<span class="nav-badge ml-auto rounded-full bg-amber-400 px-2 text-xs/5 font-semibold text-ink tabular-nums">{{ number_format($toReview) }}</span>@endif
                            </a>
                        @endcan
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div class="side-text flex items-center gap-3 px-6 py-3 text-sm whitespace-nowrap"><x-icon name="help" class="size-5 text-slate-400" /><span>Guide: <a class="ml-1 font-medium text-white underline-offset-2 hover:underline" href="{{ route('help', 'english') }}" target="_blank">English</a>, <a class="font-medium text-white underline-offset-2 hover:underline" href="{{ route('help', 'roman-urdu') }}" target="_blank">Roman Urdu</a></span></div>
        <div class="side-row flex items-center gap-1 border-t border-white/10 p-3">
            <a href="{{ route('account') }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-[0.625rem] p-2 hover:bg-white/10" title="Your account">
                <span class="tone size-9 bg-brand text-sm font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($me->name, 0, 1)) }}</span>
                <span class="side-text min-w-0"><span class="block truncate text-sm font-semibold text-white">{{ $me->name }}</span><span class="block text-[0.8125rem] text-slate-400">{{ $me->roles->pluck('name')->join(', ') }}</span></span></a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="flex size-9 items-center justify-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white" aria-label="Sign out" title="Sign out"><x-icon name="exit" /></button></form>
        </div>
    </aside>

    <div class="side-pad lg:pl-64">
        <header class="sticky top-0 z-20 flex h-16 items-center gap-2 border-b border-slate-200 bg-white px-4 sm:gap-3 lg:px-6">
            <button type="button" class="btn btn-icon -ml-2 lg:hidden" @click="menu = true" aria-label="Open menu"><x-icon name="menu" /></button>
            <button type="button" class="btn btn-icon max-lg:hidden" data-fold aria-label="Make the menu smaller or larger" title="Make the menu smaller or larger"><x-icon name="panel" /></button>
            @if (request()->routeIs('dashboard', 'search'))
                <p class="min-w-0 flex-1 truncate text-sm text-slate-600 max-sm:invisible">{{ now()->format('l, j F Y') }}</p>
            @else
                <form action="{{ route('search') }}" class="relative min-w-0 flex-1 max-sm:hidden" role="search">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-500" />
                    <input type="search" name="q" required maxlength="1000" dir="auto" class="field max-w-md border-transparent! bg-slate-100! pl-9! focus:bg-white!" placeholder="Who do you need?" aria-label="Search CVs: who do you need?">
                </form>
                <span class="flex-1 sm:hidden"></span>
            @endif
            @if ($basicModeReason && ! $aiStopped)
                <div class="relative" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
                    <button type="button" class="inline-flex min-h-9 items-center gap-2 rounded-full border border-amber-300 bg-amber-50 px-3 text-[0.8125rem] font-semibold whitespace-nowrap text-amber-900 transition-colors hover:bg-amber-100" @click="open = !open" :aria-expanded="open"><span class="size-2 rounded-full bg-amber-500" aria-hidden="true"></span>Basic mode</button>
                    <div x-cloak x-show="open" x-transition.opacity.duration.120ms class="absolute right-0 mt-2 w-80 rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-pop max-sm:fixed max-sm:inset-x-4 max-sm:w-auto">
                        <p class="font-semibold text-slate-900">{{ $basicModeReason }}</p>
                        <p class="mt-1 text-slate-600">CVs are read with keywords and patterns, so please check details more carefully.</p>
                        @can('manage settings')<a class="btn btn-sm mt-4" href="{{ route('settings', ['tab' => 'ai']) }}">Open AI settings</a>@endcan
                    </div>
                </div>
            @endif
            <livewire:notification-bell />
            @can('upload cvs')@unless (request()->routeIs('upload'))<a class="btn btn-sm btn-primary max-md:hidden" href="{{ route('upload') }}"><x-icon name="upload" class="size-4" />Upload CVs</a>@endunless @endcan
        </header>
        @if ($aiStopped)
            <div class="border-b border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-950 lg:px-8" role="status"><strong>Basic mode.</strong> {{ $basicModeReason }} CVs are read with keywords and patterns, so please check details more carefully.</div>
        @endif
        <main id="main" class="mx-auto max-w-7xl space-y-6 px-4 py-6 lg:p-8" tabindex="-1">
            {{ $slot }}
        </main>
    </div>

    @if (session('status'))<div id="flash" hidden>{{ session('status') }}</div>@endif
    <dialog id="ask" class="ask" aria-labelledby="ask-title" aria-describedby="ask-text">
        <form method="dialog">
            <span data-tone="question" class="tone mx-auto mb-5 size-16" aria-hidden="true">@foreach (['trash', 'help', 'alert', 'clock'] as $i)<x-icon :name="$i" class="size-8" data-i="{{ $i }}" />@endforeach</span>
            <h2 id="ask-title" class="text-xl! text-balance"></h2>
            <p id="ask-text" data-text class="mt-2 text-[0.9375rem]/6 text-pretty text-slate-600"></p>
            <label data-word hidden class="mt-5 block text-left text-sm font-medium">Type <span class="font-semibold"></span> to continue<input class="field mt-1.5" autocomplete="off" spellcheck="false"></label>
            <div class="mt-7 flex gap-3"><button type="button" class="btn flex-1" data-cancel>Cancel</button><button data-ok value="ok" class="btn flex-1"></button></div>
        </form>
    </dialog>

    <div x-data="toasts" @toast.window="add($event.detail)" class="pointer-events-none fixed inset-x-4 top-20 z-50 flex flex-col items-end gap-3 sm:left-auto sm:right-6" role="status" aria-live="polite">
        <template x-for="t in items" :key="t.id">
            <div class="toast pointer-events-auto flex w-full gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-pop sm:w-96" @mouseenter="hold(t.id, true)" @mouseleave="hold(t.id, false)">
                @foreach (['success', 'info', 'warning', 'error'] as $type)<x-tone :type="$type" class="size-9" x-show="t.type === '{{ $type }}'" />@endforeach
                <div class="min-w-0 flex-1 pt-0.5 text-sm"><p class="font-semibold text-slate-900" x-text="t.title"></p><p class="mt-0.5 break-words text-slate-700" x-text="t.text"></p><a class="link mt-2 inline-block" x-show="t.url" :href="t.url" x-text="t.action"></a></div>
                <button type="button" class="btn btn-icon -mr-1 -mt-1 size-8!" @click="drop(t.id)" aria-label="Close message"><x-icon name="x" class="size-4" /></button>
            </div>
        </template>
    </div>
    @if (config('cv.idle_minutes') > 0 && ! request()->hasCookie(auth()->guard()->getRecallerName()))<form id="idle-out" method="POST" action="{{ route('logout') }}" hidden>@csrf<input type="hidden" name="idle" value="1"></form>@endif
    @livewireScripts
</body>
</html>
