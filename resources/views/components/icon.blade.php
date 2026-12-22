@props(['name'])
@php($paths = [
    'home' => 'M3 11l9-8 9 8M5 9.5V21h5v-6h4v6h5V9.5',
    'upload' => 'M12 16V4m0 0L7 9m5-5l5 5M4 16v4h16v-4',
    'search' => 'M11 18a7 7 0 100-14 7 7 0 000 14zm5-2l5 5',
    'people' => 'M9 11a4 4 0 100-8 4 4 0 000 8zm-7 10a7 7 0 0114 0M16 3.5a4 4 0 010 7M18 14.5a7 7 0 014 6.5',
    'list' => 'M4 7h16v13H4zM9 7V4h6v3M4 12h16',
    'alert' => 'M12 4L2.5 20h19L12 4zm0 6v4m0 3v.01',
    'cog' => 'M4 7h9m4 0h3M4 17h3m4 0h9M15 9a2 2 0 100-4 2 2 0 000 4zM9 19a2 2 0 100-4 2 2 0 000 4z',
    'help' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9.5a2.5 2.5 0 113.5 2.3c-.7.3-1 .8-1 1.7m0 3v.01',
    'bell' => 'M6 17V11a6 6 0 1112 0v6l1.5 2h-15L6 17zm4 4h4',
    'menu' => 'M4 6h16M4 12h16M4 18h16',
    'x' => 'M6 6l12 12M18 6L6 18',
    'download' => 'M12 4v12m0 0l-5-5m5 5l5-5M4 20h16',
    'phone' => 'M6 3h3l2 5-2.5 1.5a12 12 0 006 6L16 13l5 2v3a3 3 0 01-3 3A15 15 0 013 6a3 3 0 013-3z',
    'folder' => 'M3 6h6l2 2h10v11H3z',
    'file' => 'M6 3h8l4 4v14H6zM14 3v4h4',
])
<svg {{ $attributes->merge(['class' => 'size-5 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] }}"/></svg>
