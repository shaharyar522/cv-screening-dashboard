<div @if ($exports->contains('status', 'queued')) wire:poll.3s @endif>
    @if ($exports->isNotEmpty())
        @php($ready = $exports->where('status', 'ready'))
        <section class="card" aria-label="Your ZIP files">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="flex-1">Your ZIP files</h2>
                @if ($ready->count() > 1)
                    <button type="button" class="btn btn-sm" x-data x-on:click="{{ Js::from($ready->map(fn ($e) => route('export', $e))->values()) }}.forEach((url, i) => setTimeout(() => { const a = document.createElement('a'); a.href = url; a.download = ''; a.click(); }, i * 1500))"><x-icon name="download" class="size-4" />Download all {{ $ready->count() }} ZIPs</button>
                @endif
            </div>
            <p class="hint">Kept for 24 hours. Your browser may ask you to allow several downloads.</p>
            <ul class="mt-2 divide-y divide-slate-100 text-sm">
                @foreach ($exports as $export)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5" wire:key="z{{ $export->id }}">
                        <div class="min-w-0 flex-1 max-sm:basis-full"><p class="truncate font-medium">{{ $export->name ?? 'CVs' }}</p><p class="text-slate-600">{{ $export->file_count }} {{ $export->file_count === 1 ? 'CV' : 'CVs' }}, {{ $export->created_at->format('j M, g:i a') }}</p></div>
                        @if ($export->status === 'ready')<a class="btn btn-sm" href="{{ route('export', $export) }}"><x-icon name="download" class="size-4" />Download</a>
                        @elseif ($export->status === 'failed')<span class="chip chip-ask">Could not be made. Try again.</span>
                        @else<span class="chip chip-brand">Preparing</span>@endif
                        <button type="button" class="btn btn-icon" title="Delete ZIP" wire:click="delete('{{ $export->id }}')" aria-label="Delete ZIP {{ $export->name }}"><x-icon name="x" class="size-4" /></button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
