<div class="relative" x-data="{ open: false }" wire:poll.15s="check" @keydown.escape="open = false" @click.outside="open = false">
    <button type="button" class="btn btn-icon relative" @click="open = !open" :aria-expanded="open" aria-label="Notifications{{ $unread ? ", $unread new" : '' }}">
        <x-icon name="bell" />
        @if ($unread)<span class="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-red-600 px-1 text-center text-xs/5 font-semibold text-white ring-2 ring-white">{{ $unread > 9 ? '9+' : $unread }}</span>@endif
    </button>
    <div x-cloak x-show="open" x-transition.opacity.duration.120ms class="absolute right-0 z-20 mt-2 w-96 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-pop max-sm:fixed max-sm:inset-x-4 max-sm:w-auto">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-3.5"><p class="font-semibold text-slate-900">Notifications</p>@if ($unread)<button type="button" class="link text-sm" wire:click="markRead">Mark all as read</button>@endif</div>
        <ul class="max-h-[24rem] divide-y divide-slate-100 overflow-y-auto">
            @forelse ($items as $item)
                <li wire:key="n{{ $item['id'] }}" @class(['relative flex gap-3 px-5 py-3.5 text-sm', 'bg-brand-soft/40' => $item['new'], 'hover:bg-slate-50' => $item['url']])>
                    <x-tone :type="$item['type']" class="size-9" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold text-slate-900">{{ $item['title'] }}@if ($item['new'])<span class="sr-only"> (new)</span>@endif</p>
                        <p class="mt-0.5 text-slate-700">{{ $item['message'] }}</p>
                        <p class="mt-1 flex justify-between gap-3 text-[0.8125rem] text-slate-600"><span>{{ $item['when'] }}</span>@if ($item['url'])<a class="link after:absolute after:inset-0" href="{{ $item['url'] }}">{{ $item['action'] }}</a>@endif</p>
                    </div>
                </li>
            @empty
                <li class="px-6 py-10 text-center text-sm text-slate-600"><span class="tone mx-auto mb-3 size-11 bg-slate-100 text-slate-500"><x-icon name="bell" /></span><p class="font-semibold text-slate-900">Nothing new</p><p class="mt-1">You are told here when an import finishes or fails, and when a large ZIP is ready.</p></li>
            @endforelse
        </ul>
    </div>
</div>
