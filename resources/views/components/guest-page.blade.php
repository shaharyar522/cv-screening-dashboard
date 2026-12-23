@props(["title"])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-white! lg:grid lg:grid-cols-[5fr_6fr]">
    <div class="on-dark bg-ink bg-[radial-gradient(120%_90%_at_100%_0%,#1f4a8c_0%,transparent_60%)] px-6 py-6 text-white lg:flex lg:flex-col lg:p-14">
        <x-brand on-dark />
        <div class="my-auto hidden max-w-md lg:block">
            <p class="text-4xl/12 font-semibold tracking-tight text-balance">Find the right person in a pile of CVs.</p>
            <p class="mt-5 text-lg/8 text-slate-300">Upload the CVs, write who you need, and call the people who match.</p>
            <ul class="mt-10 space-y-4 text-slate-200">
                @foreach (['search' => 'Search in English, Urdu or Roman Urdu', 'phone' => 'Every shortlist has phone numbers and a ZIP of the CVs', 'lock' => 'CVs stay private, and every view and download is recorded'] as $icon => $line)
                    <li class="flex items-center gap-3"><x-icon :name="$icon" class="size-5 text-[#8ab8ff]" />{{ $line }}</li>
                @endforeach
            </ul>
        </div>
    </div>
    <main class="flex flex-col px-6 py-12 lg:justify-center lg:p-14">
        <div class="mx-auto w-full max-w-sm">
            <h1 class="mb-6">{{ $title }}</h1>
            @if (session('status'))
                <p class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-900" role="status">{{ session('status') }}</p>
            @endif
            {{ $slot }}
        </div>
    </main>
</body>
</html>
