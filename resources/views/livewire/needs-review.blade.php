<div class="space-y-6">
    <h1>Needs review</h1>
    <div class="card p-0! sm:p-0!">
        <div class="tabs" role="tablist">
            <button type="button" role="tab" aria-selected="{{ $tab === 'cvs' ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $tab === 'cvs']) wire:click="show('cvs')">CVs to check <span class="count">{{ $cvCount }}</span></button>
            <button type="button" role="tab" aria-selected="{{ $tab === 'duplicates' ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $tab === 'duplicates']) wire:click="show('duplicates')">Possible duplicate people <span class="count">{{ $duplicateCount }}</span></button>
        </div>
        @if ($cvs)
            <ul class="divide-y divide-slate-200">
                @forelse ($cvs as $cv)
                    <li class="flex flex-wrap items-center gap-2 p-4 text-sm sm:px-5" wire:key="v{{ $cv->id }}">
                        <div class="min-w-60 flex-1"><p class="font-semibold break-all text-slate-900">{{ $cv->candidate?->full_name ?? $cv->original_name }}</p><p class="text-slate-600">{{ $cv->error_message }}</p></div>
                        <x-status :status="$cv->status" />
                        @if ($cv->candidate_id)
                            <a class="btn btn-sm" href="{{ route('candidate', $cv->candidate_id) }}">Open</a>
                            @can('update', $cv)<button type="button" class="btn btn-sm" wire:click="markReviewed({{ $cv->id }})"><x-icon name="check" class="size-4" />Checked, it is fine</button>@endcan
                        @else
                            @can('download', $cv)<a class="btn btn-sm" href="{{ route('cv.download', $cv) }}"><x-icon name="download" class="size-4" />Download</a>@endcan
                            @can('create', \App\Models\Candidate::class)<button type="button" class="btn btn-sm" wire:click="enterManually({{ $cv->id }})"><x-icon name="edit" class="size-4" />Enter details by hand</button>@endcan
                            @can('delete', $cv)<button type="button" class="btn btn-sm btn-danger" wire:click="deleteCv({{ $cv->id }})" wire:ask="Delete this CV file? This cannot be undone."><x-icon name="trash" class="size-4" />Delete</button>@endcan
                        @endif
                        @can('update', $cv)<button type="button" class="btn btn-sm" wire:click="retry({{ $cv->id }})"><x-icon name="refresh" class="size-4" />Retry</button>@endcan
                    </li>
                @empty
                    <li class="empty"><x-tone type="success" class="mx-auto mb-4 size-14" /><p class="font-semibold text-slate-900">Nothing to check</p><p class="mt-1">CVs that could not be read well appear here.</p></li>
                @endforelse
            </ul>
            @if ($cvs->hasPages())<div class="border-t border-slate-200 p-4">{{ $cvs->links() }}</div>@endif
        @else
            <ul class="divide-y divide-slate-200">
                @forelse ($duplicates as $d)
                    <li class="space-y-3 p-4" wire:key="d{{ $d->id }}">
                        <p class="text-sm font-medium">{{ $d->reason }}</p>
                        <div class="grid gap-3 md:grid-cols-2">
                            @foreach ([$d->candidate, $d->other] as $c)
                                <div class="rounded-lg border border-slate-200 p-3 text-sm">
                                    <a class="name text-base" href="{{ route('candidate', $c) }}">{{ $c->displayName() }}</a>
                                    <p>{{ collect([$c->current_title, $c->city])->filter()->join(', ') }}</p><p class="text-slate-600">{{ collect([$c->email, $c->phone])->filter()->join(', ') }}</p>
                                    <p class="text-slate-600">Added {{ $c->created_at->format('j M Y') }}, {{ \App\Support\Text::months($c->total_experience_months) }}</p>
                                    @can('edit candidates')<button type="button" class="btn btn-sm mt-2" wire:click="merge({{ $d->id }}, {{ $c->id }})" wire:ask="Join both records into this one? Both CV files are kept. This cannot be undone.">Merge into this one</button>@endcan
                                </div>
                            @endforeach
                        </div>
                        @can('edit candidates')<button type="button" class="btn btn-sm" wire:click="keepBoth({{ $d->id }})">Different people, keep both</button>@endcan
                    </li>
                @empty
                    <li class="empty"><x-tone type="success" class="mx-auto mb-4 size-14" /><p class="font-semibold text-slate-900">No possible duplicates</p><p class="mt-1">People with the same email or phone number appear here.</p></li>
                @endforelse
            </ul>
            @if ($duplicates->hasPages())<div class="border-t border-slate-200 p-4">{{ $duplicates->links() }}</div>@endif
        @endif
    </div>
</div>
