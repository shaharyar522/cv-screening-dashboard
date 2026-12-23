<div class="space-y-6">
    <h1>Jobs and shortlists</h1>
    @can('shortlist')
        <form class="card space-y-3" wire:submit="create">
            <h2>New job</h2>
            <div class="grid gap-3 md:grid-cols-[1fr_2fr]">
                <div><label class="field-label" for="title">Title</label><input id="title" class="field" wire:model="title" placeholder="Accounts officer">@error('title')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="requirement">Who do you need?</label><input id="requirement" class="field" dir="auto" wire:model="requirement" placeholder="Accounts and QuickBooks, minimum 2 years, Lahore"></div>
            </div>
            <button class="btn btn-primary" ><x-icon name="plus" class="size-4" />Create job</button>
        </form>
    @endcan
    <section class="card overflow-x-auto p-0! sm:p-0!">
        @can('download cvs')
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-4 py-3 sm:px-5">
                <button type="button" class="btn btn-sm btn-primary" wire:click="zips" wire:loading.attr="disabled" x-bind:disabled="!$wire.selected.length"><x-icon name="download" class="size-4" />Make ZIPs of selected lists</button>
                <span class="hint">Tick one or more lists. Each list becomes its own ZIP.</span>
            </div>
        @endcan
        <table class="table stack w-full sm:min-w-2xl">
            <thead class="bg-slate-50"><tr>@can('download cvs')<th scope="col"><span class="sr-only">Select</span></th>@endcan<th scope="col">Title</th><th scope="col">Requirement</th><th scope="col">People</th><th scope="col">Selected</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @foreach ($jobs as $job)
                    <tr wire:key="j{{ $job->id }}" class="row">
                        @can('download cvs')<td class="w-8">@if ($job->applications_count)<input type="checkbox" class="size-4" value="{{ $job->id }}" wire:model="selected" aria-label="Select {{ $job->title }}">@endif</td>@endcan
                        <td><a class="name max-sm:text-base" href="{{ route('job', $job) }}">{{ $job->title }}</a></td><td data-label="Needs" dir="auto" class="text-slate-600">{{ $job->requirement_text === $job->title ? '' : $job->requirement_text }}</td><td data-label="People">{{ $job->applications_count }}</td><td data-label="Selected">{{ $job->selected_count }}</td><td data-label="Status"><span @class(['chip', 'chip-yes' => $job->status === 'open', 'chip-no' => $job->status !== 'open'])>{{ ucfirst($job->status) }}</span></td>
                    </tr>
                @endforeach
                @if ($jobs->isEmpty())<tr><td colspan="6"><div class="empty">No lists yet. Create a job above, then add the people who match.</div></td></tr>@endif
            </tbody>
        </table>
        @if ($jobs->hasPages())<div class="border-t border-slate-200 p-4">{{ $jobs->links() }}</div>@endif
    </section>
    @can('download cvs')<livewire:ready-zips />@endcan
</div>
