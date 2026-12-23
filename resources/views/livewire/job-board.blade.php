@php($stages = \App\Models\JobApplication::STAGES)
<div class="space-y-6">
    <div class="flex flex-wrap items-start gap-3">
        <div class="min-w-0 flex-1 max-sm:basis-full">
            <h1>{{ $job->title }} @if ($job->status !== 'open')<span class="chip chip-no align-middle">Closed</span>@endif</h1>
            @if ($job->requirement_text && $job->requirement_text !== $job->title)<p class="mt-1 text-slate-700" dir="auto">{{ $job->requirement_text }}</p>@endif
        </div>
        @can('shortlist')
            <button type="button" class="btn" wire:click="edit"><x-icon name="edit" class="size-4" />Edit</button>
            <button type="button" class="btn" wire:click="toggleStatus">{{ $job->status === 'open' ? 'Close job' : 'Open again' }}</button>
            <button type="button" class="btn btn-danger" wire:click="deleteJob" wire:ask="Delete this list? The people and their CVs are kept."><x-icon name="trash" class="size-4" />Delete list</button>
        @endcan
    </div>
    @if ($editing)
        <form class="card space-y-3" wire:submit="save">
            <div><label class="field-label" for="title">Title</label><input id="title" class="field" wire:model="title">@error('title')<p class="error">{{ $message }}</p>@enderror</div>
            <div><label class="field-label" for="req">Who do you need?</label><textarea id="req" rows="2" class="field" dir="auto" wire:model="requirement"></textarea></div>
            <div class="flex gap-2"><button class="btn btn-primary">Save</button><button type="button" class="btn" wire:click="$set('editing', false)">Cancel</button></div>
        </form>
    @endif

    @can('shortlist')
        @if ($job->status === 'open')
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-primary" wire:click="addMatches"><x-icon name="person-plus" class="size-4" />Add all full matches</button>
                <a class="btn" href="{{ route('search', ['job' => $job->id]) }}"><x-icon name="search" class="size-4" />Search and choose</a>
            </div>
        @endif
    @endcan

    <section class="card p-0! sm:p-0!" aria-label="People on this list">
        <div class="tabs" role="tablist">
            @foreach (['' => 'Everyone', ...$stages] as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $stage === $key ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $stage === $key]) wire:click="showStage('{{ $key }}')">{{ $label }} <span class="count">{{ $key === '' ? $counts->sum() : ($counts[$key] ?? 0) }}</span></button>
            @endforeach
        </div>
        @if ($people->total())
            <div class="toolbar">
                @canany(['download cvs', 'shortlist'])
                    <button type="button" class="btn btn-sm" wire:click="selectAll">Select all {{ $people->total() }}</button>
                    <button type="button" class="btn btn-sm" x-cloak x-show="$wire.selected.length" x-on:click="$wire.selected = []"><span x-text="'Clear (' + $wire.selected.length + ')'"></span></button>
                @endcanany
                @can('download cvs')
                    <button type="button" class="btn btn-sm btn-primary" wire:click="zip" wire:loading.attr="disabled" wire:target="zip"><x-icon name="download" class="size-4" /><span x-text="$wire.selected.length ? 'Download ' + $wire.selected.length + ' as ZIP' : 'Download all as ZIP'">Download all as ZIP</span></button>
                @endcan
                @can('shortlist')
                    <select class="field w-auto! min-h-9! py-1! text-[0.8125rem]!" aria-label="Move selected people to" x-bind:disabled="!$wire.selected.length" x-on:change="if ($el.value) { $wire.moveSelected($el.value); $el.value = '' }"><option value="">Move selected to</option>@foreach ($stages as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>
                    <button type="button" class="btn btn-sm" x-bind:disabled="!$wire.selected.length" x-on:click="if (await ask('Take ' + $wire.selected.length + ' off this list? Their CVs are kept.')) $wire.removeSelected()"><x-icon name="x" class="size-4" />Remove from list</button>
                @endcan
                @can('delete candidates')
                    <button type="button" class="btn btn-sm btn-danger" x-bind:disabled="!$wire.selected.length" x-on:click="if (await ask('Delete ' + $wire.selected.length + ' selected from the whole system, with their CV files and notes? This cannot be undone.')) $wire.deleteSelected()"><x-icon name="trash" class="size-4" />Delete CVs</button>
                @endcan
            </div>
            <ul class="divide-y divide-slate-200" wire:loading.class="opacity-50" wire:target="showStage,moveSelected,removeSelected,deleteSelected">
                @foreach ($people as $a)
                    @php($c = $a->candidate)
                    <li class="row flex gap-3 p-4 sm:gap-4 sm:p-5" wire:key="a{{ $a->id }}-{{ $a->stage }}">
                        @canany(['download cvs', 'shortlist'])<input type="checkbox" class="mt-1.5 size-4 shrink-0" value="{{ $a->id }}" wire:model="selected" aria-label="Select {{ $c->displayName() }}">@endcanany
                        <div class="grid min-w-0 flex-1 gap-x-6 gap-y-3 lg:grid-cols-[1fr_1fr_auto] lg:items-center">
                            <div class="min-w-0">
                                <a class="name text-[1.0625rem]" href="{{ route('candidate', $c) }}">{{ $c->displayName() }}</a>
                                @if ($a->score !== null)<span class="chip chip-brand ml-1">{{ $a->score }} out of 100</span>@endif
                                <p class="text-sm text-slate-700">{{ collect([$c->current_title, $c->city])->filter()->join(', ') }}</p>
                                <p class="text-sm text-slate-600">{{ \App\Support\Text::months($c->total_experience_months) }}</p>
                            </div>
                            <div class="min-w-0 space-y-1 text-sm">
                                <x-phone :phone="$c->phone" :normalised="$c->phone_normalised" />
                                @if ($c->email)<p><a class="link break-all" href="mailto:{{ $c->email }}">{{ $c->email }}</a></p>@endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @can('shortlist')<select class="field w-auto! min-h-9! py-1!" aria-label="Stage of {{ $c->displayName() }}" wire:change="move({{ $a->id }}, $event.target.value)">@foreach ($stages as $key => $name)<option value="{{ $key }}" @selected($key === $a->stage)>{{ $name }}</option>@endforeach</select>@else<span class="chip chip-no">{{ $stages[$a->stage] }}</span>@endcan
                                @if ($c->latestCv)@can('download cvs')<a class="btn btn-sm" href="{{ route('cv.download', $c->latestCv) }}"><x-icon name="download" class="size-4" />Download CV</a>@endcan @endif
                                @can('shortlist')<button type="button" class="btn btn-icon" title="Remove from list" wire:click="remove({{ $a->id }})" wire:ask="Take this person off the list? Their CV is kept." aria-label="Remove {{ $c->displayName() }} from list"><x-icon name="x" class="size-4" /></button>@endcan
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($people->hasPages())<div class="border-t border-slate-200 p-4">{{ $people->links() }}</div>@endif
        @else
            <div class="empty"><span class="tone tone-info mx-auto mb-4 size-14"><x-icon name="people" class="size-7" /></span><p class="font-semibold text-slate-900">{{ $counts->sum() ? 'Nobody is at this stage.' : 'Nobody is on this list yet.' }}</p>@if (! $counts->sum() && $job->status === 'open')<p class="mt-1">Press Add all full matches to fill it from your CVs, or Search and choose to pick people yourself.</p>@endif</div>
        @endif
    </section>

    @can('download cvs')<livewire:ready-zips :job-id="$job->id" />@endcan
</div>
