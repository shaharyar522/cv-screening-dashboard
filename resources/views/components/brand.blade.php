@props(['onDark' => false])
<span {{ $attributes->class(['inline-flex items-center gap-3', $onDark ? 'text-white' : 'text-navy']) }}>
    <svg viewBox="0 0 32 32" class="size-9 shrink-0" aria-hidden="true"><rect width="32" height="32" rx="8" fill="{{ $onDark ? '#fff' : '#0f233c' }}"/><path d="M10 6.500h8l5 5v14H10z" fill="none" stroke="{{ $onDark ? '#0f233c' : '#fff' }}" stroke-width="2" stroke-linejoin="round"/><path d="M13 17.500l2.500 2.500 4.500-4.500" fill="none" stroke="{{ $onDark ? '#1d5fc4' : '#8ab8ff' }}" stroke-width="2.400" stroke-linecap="round" stroke-linejoin="round"/></svg>
    <span class="side-text text-lg font-semibold tracking-tight">CV Screening</span>
</span>
