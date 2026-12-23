<div class="space-y-6" @if ($running) wire:poll.2s @endif>
    <div class="flex flex-wrap items-center gap-3">
        <div class="flex-1 max-sm:basis-full">
            <h1>{{ $batch->name }}</h1>
            <p class="hint mt-1">{{ match ($batch->status) { 'importing' => 'Opening the files', 'processing' => 'Reading CVs. You can leave this page; the work continues.', 'finished' => 'Finished', default => 'This import stopped because of an error. Please upload the files again.' } }}</p>
        </div>
        @can('delete candidates')@if (! $running || $stalled)<button type="button" class="btn btn-danger" wire:click="deleteImport" wire:loading.attr="disabled" wire:ask="Delete this import, with all its people, notes and CV files? This cannot be undone."><x-icon name="trash" class="size-4" />Delete this import</button>@endif @endcan
        <a class="btn" href="{{ route('upload') }}"><x-icon name="upload" class="size-4" />Upload more</a>
        <a class="btn btn-primary" href="{{ route('search') }}"><x-icon name="search" class="size-4" />Search CVs</a>
    </div>

    @if ($stalled)
        <div class="notice" role="alert">Nothing has moved for 2 minutes. The background worker may be closed. On Windows, run <strong>start.bat</strong> again and keep its windows open.</div>
    @endif

    <section class="card" aria-live="polite">
        @php($percent = $batch->total ? round($batch->processed / $batch->total * 100) : ($running ? 0 : 100))
        <div class="flex items-baseline justify-between text-sm"><span class="font-medium">{{ number_format($batch->processed) }} of {{ number_format($batch->total) }} done</span><span>{{ $percent }}%</span></div>
        <progress class="mt-2 h-3 w-full accent-brand" max="100" value="{{ $percent }}" aria-label="Import progress"></progress>
        <dl class="mt-5 grid grid-cols-2 gap-4 sm:grid-cols-5">
            @foreach (['Total' => $batch->total, 'Ready' => $byStatus['ready'] ?? 0, 'Needs review' => $byStatus['needs_review'] ?? 0, 'Failed' => $batch->failed, 'Duplicate' => $batch->duplicates] as $label => $n)
                <div><dt class="text-sm text-slate-600">{{ $label }}</dt><dd class="text-2xl font-semibold tracking-tight text-slate-900">{{ number_format($n) }}</dd></div>
            @endforeach
        </dl>
    </section>

    @can('shortlist')
        <section class="card border-brand/40!" aria-label="Shortlist from this import">
            @if (! $batch->job)
                <h2>Who do you need from these CVs?</h2>
                <p class="hint mt-1">People who match get their own list, with phone numbers and a ZIP to download.@if ($running) You can write this now, while the CVs are being read.@endif</p>
                <form class="mt-3 space-y-3" wire:submit="setNeed">
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <input class="field sm:flex-1" dir="auto" maxlength="1000" wire:model="need" aria-label="Who do you need" placeholder="Accounts and HR experience, minimum 2 years">
                        @if ($jobs->isNotEmpty())<select class="field sm:w-56!" wire:model="jobId" aria-label="Or choose a job"><option value="">or choose a job</option>@foreach ($jobs as $job)<option value="{{ $job->id }}">{{ $job->title }}</option>@endforeach</select>@endif
                        <button class="btn btn-primary" ><x-icon name="search" class="size-4" />Find matches</button>
                    </div>
                    @error('need')<p class="error">{{ $message }}</p>@enderror
                </form>
            @else
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-0 flex-1"><h2>Matches for “<span dir="auto">{{ $batch->job->title }}</span>”</h2>
                        <p class="mt-1 text-sm text-slate-700" role="status">{{ $matches ? "{$matches['full']} full, {$matches['partial']} partial, {$matches['check']} to check, from this import. $onList on the list now." : 'The matches will be here when all CVs have been read.' }}</p></div>
                    <button type="button" class="btn btn-sm" wire:click="changeNeed">Change</button>
                </div>
                @if ($matches)
                    <div class="mt-4 flex flex-wrap gap-3">
                        @if ($matches['full'])<button type="button" class="btn btn-primary" wire:click="shortlistMatches"><x-icon name="person-plus" class="size-4" />Shortlist {{ $matches['full'] === 1 ? 'the full match' : "all {$matches['full']} full matches" }}</button>@endif
                        <a class="btn" href="{{ route('search', ['job' => $batch->job->id]) }}">See all matches</a>
                        @if ($onList)<a class="btn" href="{{ route('job', $batch->job) }}">Open the list</a>@endif
                    </div>
                @endif
            @endif
        </section>
    @endcan

    @if ($problems->isNotEmpty())
        <section class="card">
            <h2 class="mb-2">Please check</h2>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($problems as $cv)
                    <li class="flex flex-wrap items-center gap-3 py-2.5" wire:key="p{{ $cv->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ $cv->original_name }}</p>
                            <p class="text-slate-600">{{ $cv->error_message }}</p>
                        </div>
                        <x-status :status="$cv->status" />
                        @if ($cv->candidate_id)<a class="btn btn-sm" href="{{ route('candidate', $cv->candidate_id) }}">Open</a>@endif
                        <button type="button" class="btn btn-sm" wire:click="retry({{ $cv->id }})"><x-icon name="refresh" class="size-4" />Retry</button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $problems->links() }}</div>
        </section>
    @endif

    @foreach (['rejected' => ['Not imported', 'These files could not be accepted.'], 'duplicates' => ['Duplicates skipped', 'The same file was already in the system.']] as $key => [$title, $text])
        @if (! empty($batch->report[$key]))
            <details class="card" @if ($key === 'rejected') open @endif>
                <summary class="font-semibold">{{ $title }} ({{ count($batch->report[$key]) }})</summary>
                <p class="hint mt-1">{{ $text }}</p>
                <ul class="mt-3 max-h-80 divide-y divide-slate-100 overflow-y-auto text-sm">
                    @foreach ($batch->report[$key] as $row)
                        <li class="py-2"><span class="font-medium break-all">{{ $row['name'] }}</span>@isset($row['reason'])<span class="block text-slate-600">{{ $row['reason'] }}</span>@endisset</li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endforeach
</div>
