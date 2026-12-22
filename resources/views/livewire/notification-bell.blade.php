<div class="relative" x-data="{ open: false }" wire:poll.15s @keydown.escape="open = false" @click.outside="open = false">
    <button type="button" class="relative rounded-lg p-1.5 text-slate-600 hover:bg-slate-100" @click="open = !open; if (!open) $wire.markRead()" :aria-expanded="open" aria-label="Notifications{{ $unread ? ", $unread new" : '' }}">
        <x-icon name="bell" />
        @if ($unread)<span class="absolute -right-1 -top-1 rounded-full bg-red-700 px-1.5 text-xs font-semibold text-white">{{ $unread }}</span>@endif
    </button>
    <div x-cloak x-show="open" class="absolute right-0 z-20 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
        @forelse ($items as $item)
            <a wire:key="{{ $item->id }}" href="{{ route('export', $item->data['export_id']) }}" @class(['block rounded-lg px-3 py-2 text-sm hover:bg-slate-50', 'font-semibold' => ! $item->read_at])>{{ $item->data['message'] }} <span class="link">Download</span><span class="block text-xs font-normal text-slate-600">{{ $item->created_at->diffForHumans() }}</span></a>
        @empty
            <p class="hint px-3 py-2">No notifications. You will see a message here when a large ZIP is ready.</p>
        @endforelse
    </div>
</div>
