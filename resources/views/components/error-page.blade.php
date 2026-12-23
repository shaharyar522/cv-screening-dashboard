@props(['title', 'icon' => 'alert'])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-dvh flex-col items-center justify-center p-6">
    <main class="card w-full max-w-md p-8! text-center">
        <span class="tone tone-warning mx-auto mb-5 size-16"><x-icon :name="$icon" class="size-8" /></span>
        <h1 class="text-2xl!">{{ $title }}</h1>
        <p class="mt-2 text-slate-600">{{ $slot }}</p>
        <a class="btn btn-primary mt-7" href="{{ url('/') }}">Go to the dashboard</a>
    </main>
    <x-brand class="mt-8" />
</body>
</html>
