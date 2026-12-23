<div class="space-y-6">
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="flex-1">Candidates</h1>
        @can('delete candidates')@if ($fileCount || $candidates->total())
            <button type="button" class="btn btn-danger" wire:loading.attr="disabled" x-on:click="const word = await ask('Delete all CVs? This deletes every CV, person, note and prepared ZIP. It cannot be undone. Users, settings and jobs are kept.', { word: 'DELETE' }); if (word) $wire.deleteEverything(word)"><x-icon name="trash" class="size-4" />Delete all CVs</button>
        @endif @endcan
    </div>
    <section class="card grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6" aria-label="Filters">
        <div class="max-md:col-span-2"><label class="field-label" for="name">Name, title or email</label><input id="name" class="field" wire:model.live.debounce.400ms="name"></div>
        <div><label class="field-label" for="function">Job function</label><select id="function" class="field" wire:model.live="function"><option value="">All</option>@foreach ($functions as $slug => $label)<option value="{{ $slug }}">{{ $label }}</option>@endforeach</select></div>
        <div><label class="field-label" for="years">Minimum years</label><input id="years" type="number" min="0" max="50" class="field" wire:model.live.debounce.400ms="years"></div>
        <div><label class="field-label" for="city">City</label><select id="city" class="field" wire:model.live="city"><option value="">All</option>@foreach ($cities as $c)<option>{{ $c }}</option>@endforeach</select></div>
        <div><label class="field-label" for="category">Category</label><select id="category" class="field" wire:model.live="category"><option value="">All</option>@foreach ($categories as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></div>
        <div><label class="field-label" for="status">Status</label><select id="status" class="field" wire:model.live="status"><option value="">All</option>@foreach (['ready', 'needs_review', 'failed'] as $s)<option value="{{ $s }}">{{ \App\Models\CvFile::STATUS_LABELS[$s] }}</option>@endforeach</select></div>
    </section>

    <section class="card overflow-x-auto p-0! sm:p-0!">
        <div class="flex items-center justify-between px-4 py-3 text-sm"><span role="status">{{ number_format($candidates->total()) }} {{ Str::plural('candidate', $candidates->total()) }}</span><button type="button" class="link" wire:click="clear">Clear filters</button></div>
        @can('delete candidates')@if ($candidates->total())
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 px-4 py-3">
                <button type="button" class="btn btn-sm" wire:click="selectAll">Select all {{ number_format($candidates->total()) }}</button>
                <button type="button" class="btn btn-sm" x-cloak x-show="$wire.selected.length" x-on:click="$wire.selected = []">Clear</button>
                <button type="button" class="btn btn-sm btn-danger" wire:loading.attr="disabled" x-bind:disabled="!$wire.selected.length" x-on:click="if (await ask('Delete ' + $wire.selected.length + ' selected, with their CV files and notes? This cannot be undone.')) $wire.deleteSelected()"><x-icon name="trash" class="size-4" /><span x-text="'Delete selected' + ($wire.selected.length ? ' (' + $wire.selected.length + ')' : '')">Delete selected</span></button>
            </div>
        @endif @endcan
        <table class="table stack w-full sm:min-w-5xl" wire:loading.class="opacity-50">
            <thead class="bg-slate-50"><tr>
                @can('delete candidates')<th scope="col"><span class="sr-only">Select</span></th>@endcan
                @foreach ([['full_name', 'Name'], ['current_title', 'Current title'], ['city', 'City'], [null, 'Phone'], ['total_experience_months', 'Total experience'], [null, 'Category'], [null, 'Status'], ['created_at', 'Added']] as [$column, $label])
                    @if ($column)
                        <th scope="col" aria-sort="{{ ltrim($sort, '-') === $column ? (str_starts_with($sort, '-') ? 'descending' : 'ascending') : 'none' }}"><button type="button" class="font-semibold hover:underline" wire:click="sortBy('{{ $column }}')">{{ $label }}{{ $sort === $column ? ' ↑' : ($sort === "-$column" ? ' ↓' : '') }}</button></th>
                    @else
                        <th scope="col">{{ $label }}</th>
                    @endif
                @endforeach
            </tr></thead>
            <tbody>
                @forelse ($candidates as $c)
                    <tr wire:key="c{{ $c->id }}" class="row">
                        @can('delete candidates')<td class="w-8"><label class="inline-flex items-center gap-2"><input type="checkbox" class="size-4" value="{{ $c->id }}" wire:model="selected" aria-label="Select {{ $c->displayName() }}"><span class="sm:hidden">Select</span></label></td>@endcan
                        <td><a class="name max-sm:text-base" href="{{ route('candidate', $c) }}">{{ $c->displayName() }}</a></td>
                        <td data-label="Title">{{ $c->current_title }}</td><td data-label="City">{{ $c->city }}</td>
                        <td data-label="Phone">@if ($c->phone)<x-phone :phone="$c->phone" :normalised="$c->phone_normalised" />@endif</td>
                        <td data-label="Experience">{{ \App\Support\Text::months($c->total_experience_months) }}</td>
                        <td data-label="Category">{{ $c->category?->name }}</td>
                        <td data-label="Status">@if ($c->latestCv)<x-status :status="$c->latestCv->status" />@endif</td>
                        <td data-label="Added" class="whitespace-nowrap">{{ $c->created_at->format('j M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" ><div class="empty">@if ($fileCount) No candidates match these filters. @else There are no CVs yet. @can('upload cvs')<a class="link" href="{{ route('upload') }}">Upload CVs</a>@endcan @endif</div></td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($candidates->hasPages())<div class="border-t border-slate-200 p-4">{{ $candidates->links() }}</div>@endif
    </section>
</div>
