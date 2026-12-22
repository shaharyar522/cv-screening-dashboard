<div class="space-y-6">
    <h1>Needs review</h1>
    <div class="card p-0!">
        <div class="flex border-b border-slate-200 px-3" role="tablist">
            <button type="button" role="tab" aria-selected="{{ $tab === 'cvs' ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $tab === 'cvs']) wire:click="show('cvs')">CVs to check ({{ $cvCount }})</button>
            <button type="button" role="tab" aria-selected="{{ $tab === 'duplicates' ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $tab === 'duplicates']) wire:click="show('duplicates')">Possible duplicate people ({{ $duplicateCount }})</button>
        </div>
        @if ($cvs)
            <ul class="divide-y divide-slate-200">
                @forelse ($cvs as $cv)
                    <li class="flex flex-wrap items-center gap-3 p-4 text-sm" wire:key="v{{ $cv->id }}">
                        <div class="min-w-60 flex-1"><p class="font-medium break-all">{{ $cv->candidate?->full_name ?? $cv->original_name }}</p><p class="text-slate-600">{{ $cv->error_message }}</p></div>
                        <x-status :status="$cv->status" />
                        @if ($cv->candidate_id)
                            <a class="btn btn-sm" href="{{ route('candidate', $cv->candidate_id) }}">Open</a>
                            @can('update', $cv)<button type="button" class="btn btn-sm" wire:click="markReviewed({{ $cv->id }})">Checked, it is fine</button>@endcan
                        @else
                            @can('download', $cv)<a class="btn btn-sm" href="{{ route('cv.download', $cv) }}">Download</a>@endcan
                            @can('create', \App\Models\Candidate::class)<button type="button" class="btn btn-sm" wire:click="enterManually({{ $cv->id }})">Enter details by hand</button>@endcan
                            @can('delete', $cv)<button type="button" class="btn btn-sm btn-danger" wire:click="deleteCv({{ $cv->id }})" wire:confirm="Delete this CV file? This cannot be undone.">Delete</button>@endcan
                        @endif
                        @can('update', $cv)<button type="button" class="btn btn-sm" wire:click="retry({{ $cv->id }})">Retry</button>@endcan
                    </li>
                @empty
                    <li class="p-8 text-center text-slate-600">Nothing to check. Every CV was read properly.</li>
                @endforelse
            </ul>
            <div class="p-4">{{ $cvs->links() }}</div>
        @else
            <ul class="divide-y divide-slate-200">
                @forelse ($duplicates as $d)
                    <li class="space-y-3 p-4" wire:key="d{{ $d->id }}">
                        <p class="text-sm font-medium">{{ $d->reason }}</p>
                        <div class="grid gap-3 md:grid-cols-2">
                            @foreach ([$d->candidate, $d->other] as $c)
                                <div class="rounded-lg border border-slate-200 p-3 text-sm">
                                    <a class="link text-base" href="{{ route('candidate', $c) }}">{{ $c->displayName() }}</a>
                                    <p>{{ collect([$c->current_title, $c->city])->filter()->join(', ') }}</p><p class="text-slate-600">{{ collect([$c->email, $c->phone])->filter()->join(', ') }}</p>
                                    <p class="text-slate-600">Added {{ $c->created_at->format('j M Y') }}, {{ \App\Support\Text::months($c->total_experience_months) }}</p>
                                    @can('edit candidates')<button type="button" class="btn btn-sm mt-2" wire:click="merge({{ $d->id }}, {{ $c->id }})" wire:confirm="Join both records into this one? Both CV files are kept. This cannot be undone.">Merge into this one</button>@endcan
                                </div>
                            @endforeach
                        </div>
                        @can('edit candidates')<button type="button" class="btn btn-sm" wire:click="keepBoth({{ $d->id }})">Different people, keep both</button>@endcan
                    </li>
                @empty
                    <li class="p-8 text-center text-slate-600">No possible duplicates.</li>
                @endforelse
            </ul>
            <div class="p-4">{{ $duplicates->links() }}</div>
        @endif
    </div>
</div>
