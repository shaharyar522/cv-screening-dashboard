@props(['phone', 'normalised' => null])
@if (filled($phone))
    @php($digits = $normalised ?: preg_replace('/\D/', '', $phone))
    @php($international = strlen($digits) >= 11 && $digits[0] !== '0')
    <span class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
        <a class="link inline-flex min-h-8 items-center gap-1.5 font-semibold! whitespace-nowrap tabular-nums" href="tel:{{ $international ? '+' : '' }}{{ $digits }}" title="Call"><x-icon name="phone" class="size-4" />{{ $phone }}</a>
        @if ($international)<a class="btn btn-sm min-h-8! px-2.5! py-1!" href="https://wa.me/{{ $digits }}" target="_blank" rel="noopener noreferrer" aria-label="Open WhatsApp chat with {{ $phone }}"><x-icon name="chat" class="size-4 text-emerald-700" />WhatsApp</a>@endif
        <button type="button" title="Copy number" class="btn btn-icon size-8!" x-data x-cloak x-show="navigator.clipboard" x-on:click="navigator.clipboard.writeText(@js($phone)); $dispatch('toast', { text: 'Number copied.', title: 'Copied' })" aria-label="Copy {{ $phone }}"><x-icon name="copy" class="size-4" /></button>
    </span>
@else
    <span class="text-slate-600">No number</span>
@endif
