@props(['phone', 'normalised' => null])
@if (filled($phone))
    @php($digits = $normalised ?: preg_replace('/\D/', '', $phone))
    @php($international = strlen($digits) >= 11 && $digits[0] !== '0')
    <span class="inline-flex flex-wrap items-center gap-1.5">
        <a class="link inline-flex items-center gap-1.5 whitespace-nowrap" href="tel:{{ $international ? '+' : '' }}{{ $digits }}" title="Call"><x-icon name="phone" class="size-4" />{{ $phone }}</a>
        @if ($international)<a class="btn btn-sm px-2! py-1!" href="https://wa.me/{{ $digits }}" target="_blank" rel="noopener noreferrer" aria-label="Open WhatsApp chat with {{ $phone }}">WhatsApp</a>@endif
        <button type="button" class="btn btn-sm px-2! py-1!" x-data x-cloak x-show="navigator.clipboard" x-on:click="navigator.clipboard.writeText(@js($phone)); $dispatch('toast', { text: 'Number copied.' })" aria-label="Copy {{ $phone }}">Copy</button>
    </span>
@else
    <span class="text-slate-600">No number</span>
@endif
