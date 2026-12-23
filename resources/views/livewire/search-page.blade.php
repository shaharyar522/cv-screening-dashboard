@php($counts = $this->results['counts'])
<div class="space-y-6">
    <form class="hero on-dark" wire:submit="run">
        <h1 class="text-white!">Search CVs</h1>
        <label for="query" class="mt-1 block text-slate-300">Describe the person you need, in English, Urdu or Roman Urdu.</label>
        <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-start">
            <textarea id="query" wire:model="query" rows="1" maxlength="1000" dir="auto" class="field field-sizing-content max-h-40 resize-none py-3 sm:flex-1" placeholder="Accounts, HR and Purchasing experience, minimum 2 years" x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.run() }"></textarea>
            <button class="btn btn-primary"><x-icon name="search" class="size-5" />Search</button>
        </div>
        @error('query')<p class="mt-2 text-sm font-medium text-red-200">{{ $message }}</p>@enderror
        @unless ($hasCriteria)
            <div class="mt-4 flex flex-wrap items-center gap-2"><span class="text-sm text-slate-300">Try:</span>
                @foreach (['Accounts and HR experience, minimum 2 years', 'accounts aur purchasing ka 3 saal experience chahiye', 'Recruitment or HR in Lahore'] as $example)
                    <button type="button" class="hero-chip" x-on:click="$wire.query = @js($example); $wire.run()">{{ $example }}</button>
                @endforeach
            </div>
        @endunless
    </form>

    @if (! $cvCount && ! $hasCriteria)
        <section class="card">
            <div class="empty"><span class="tone tone-info mx-auto mb-4 size-16"><x-icon name="folder" class="size-8" /></span>
                <h2>There are no CVs to search yet</h2>
                @can('upload cvs')<p class="mt-2">Upload a ZIP or separate files first. Then every search looks through all of them.</p><a class="btn btn-primary mt-6" href="{{ route('upload') }}"><x-icon name="upload" class="size-4" />Upload CVs</a>
                @else<p class="mt-2">HR has not uploaded any CVs yet.</p>@endcan
            </div>
        </section>
    @endif

    @if ($ignored)
        <div class="notice" role="status">For fairness, searches never use {{ collect($ignored)->join(', ', ' or ') }}. That part was ignored.</div>
    @endif

    @if ($query !== '' && ! $hasCriteria && ! $errors->any())
        <div class="card"><p>No job function, skill or other requirement was recognised. Try naming the work, such as "accounts" or "recruitment", or add it below.</p></div>
    @endif

    @if ($cvCount || $hasCriteria)
    <section class="card space-y-4" aria-label="Search criteria">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><h2>{{ $hasCriteria ? 'How your search was understood' : 'Or choose what you need' }}</h2>@unless ($hasCriteria)<p class="hint mt-0.5">{{ number_format($cvCount) }} {{ $cvCount === 1 ? 'CV' : 'CVs' }} in the system. Results appear as soon as you choose.</p>@endunless</div>
            @if ($hasCriteria)
                <div class="flex flex-wrap items-center gap-3">
                @if (count($criteria['required_functions']) > 1)
                    <div class="inline-flex overflow-hidden rounded-lg border border-slate-300" role="group" aria-label="Match all or any functions">
                        @foreach (['all' => 'Must have ALL', 'any' => 'ANY of these'] as $mode => $label)
                            <button type="button" wire:click="setMode('{{ $mode }}')" aria-pressed="{{ $criteria['match_mode'] === $mode ? 'true' : 'false' }}" @class(['px-3 py-2 text-sm font-medium', 'bg-brand text-white' => $criteria['match_mode'] === $mode, 'bg-white hover:bg-slate-50' => $criteria['match_mode'] !== $mode])>{{ $label }}</button>
                        @endforeach
                    </div>
                    @if ($criteria['match_mode'] === 'all')<span class="hint">ANY would give {{ $counts['any_full'] }} full {{ Str::plural('match', $counts['any_full']) }}</span>@endif
                @endif
                    <button type="button" class="btn btn-sm" wire:click="clearAll">Clear all</button>
                </div>
            @endif
        </div>

        <div @class(['flex flex-wrap items-center gap-2', 'hidden' => ! $hasCriteria])>
            @foreach ($criteria['required_functions'] as $slug)
                <span class="chip chip-brand px-2.5! py-1.5!" wire:key="fn-{{ $slug }}">{{ $functions[$slug] ?? $slug }}
                    <label class="ml-1 flex items-center gap-1 font-normal">min. years <input type="number" min="0" max="50" step="0.5" value="{{ $criteria['min_years_by_function'][$slug] ?? '' }}" wire:change="setFunctionYears('{{ $slug }}', $event.target.value)" class="w-14 rounded border border-slate-300 bg-white px-1 py-0.5" aria-label="Minimum years in {{ $functions[$slug] ?? $slug }}"></label>
                    <button type="button" wire:click="removeFunction('{{ $slug }}')" class="rounded-full p-0.5 hover:bg-white" aria-label="Remove {{ $functions[$slug] ?? $slug }}"><x-icon name="x" class="size-3.5" /></button>
                </span>
            @endforeach
            @foreach (['required_skills' => '', 'preferred_skills' => ' (preferred)'] as $kind => $suffix)
                @foreach ($criteria[$kind] as $i => $skill)
                    <span class="chip chip-brand px-2.5! py-1.5!" wire:key="{{ $kind }}-{{ $skill }}">{{ $skill }}{{ $suffix }}
                        <button type="button" wire:click="removeSkill('{{ $kind }}', {{ $i }})" class="rounded-full p-0.5 hover:bg-white" aria-label="Remove {{ $skill }}"><x-icon name="x" class="size-3.5" /></button>
                    </span>
                @endforeach
            @endforeach
            @foreach (['min_total_years' => 'Total experience, years: ', 'education' => 'Education: ', 'city' => 'City: '] as $field => $label)
                @if ($criteria[$field] !== null)
                    <span class="chip chip-brand px-2.5! py-1.5!" wire:key="f-{{ $field }}">{{ $label }}{{ $criteria[$field] }}{{ $field === 'min_total_years' ? ' or more' : '' }}
                        <button type="button" wire:click="setField('{{ $field }}', '')" class="rounded-full p-0.5 hover:bg-white" aria-label="Remove {{ trim($label, ': ') }}"><x-icon name="x" class="size-3.5" /></button>
                    </span>
                @endif
            @endforeach
        </div>

        <details @if (! $hasCriteria) open @endif wire:ignore.self x-data x-on:criteria-ready.window="$el.open = false">
            <summary @class(['link text-sm', 'hidden' => ! $hasCriteria])>Add or change criteria</summary>
            <div @class(['space-y-5', 'mt-4' => $hasCriteria])>
                <div role="group" aria-label="Kind of work">
                    <p class="field-label">Kind of work <span class="font-normal text-slate-600">(choose one or more)</span></p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($functions as $slug => $name)
                            @php($on = in_array($slug, $criteria['required_functions'], true))
                            <button type="button" wire:key="pick-{{ $slug }}" wire:click="toggleFunction('{{ $slug }}')" aria-pressed="{{ $on ? 'true' : 'false' }}" @class(['inline-flex min-h-10 items-center gap-1.5 rounded-[0.625rem] border px-3.5 text-sm font-medium transition-colors', 'border-brand bg-brand-soft text-brand-dark' => $on, 'border-slate-300 bg-white text-slate-700 hover:border-brand hover:bg-brand-soft/50 hover:text-brand-dark' => ! $on])><x-icon :name="$on ? 'check' : 'plus'" class="size-4" />{{ $name }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div><label class="field-label" for="min_total_years">Total experience</label>
                        <select id="min_total_years" class="field" x-bind:value="$wire.criteria.min_total_years ?? ''" x-on:change="$wire.setField('min_total_years', $el.value)">
                            <option value="">Any</option>
                            @foreach (collect([1, 2, 3, 4, 5, 7, 10, 15])->push($criteria['min_total_years'])->filter()->unique()->sort() as $y)<option value="{{ $y }}" @selected($y == $criteria['min_total_years'])>{{ $y }} {{ $y == 1 ? 'year' : 'years' }} or more</option>@endforeach
                        </select></div>
                    <div><label class="field-label" for="education">Education</label>
                        <select id="education" class="field" x-bind:value="$wire.criteria.education ?? ''" x-on:change="$wire.setField('education', $el.value)">
                            <option value="">Any</option>
                            @foreach (collect(['Matric' => 'Matric or higher', 'Intermediate' => 'Intermediate or higher', 'Bachelor' => 'Bachelor or higher', 'Master' => 'Master or higher', 'PhD' => 'PhD'])->when($criteria['education'], fn ($c, $e) => $c->has($e) ? $c : $c->put($e, $e)) as $value => $label)<option value="{{ $value }}" @selected($value === $criteria['education'])>{{ $label }}</option>@endforeach
                        </select></div>
                    <div><label class="field-label" for="city">City</label>
                        <input id="city" class="field" list="city-list" maxlength="100" placeholder="Any" autocomplete="off" x-bind:value="$wire.criteria.city ?? ''" x-on:change="$wire.setField('city', $el.value)">
                        <datalist id="city-list">@foreach ($cities as $c)<option value="{{ $c }}"></option>@endforeach</datalist></div>
                </div>
                <form x-data="{ v: '', add(kind) { if (this.v.trim()) { $wire.addSkill(kind, this.v); this.v = '' } } }" x-on:submit.prevent="add('required_skills')">
                    <label class="field-label" for="skill">Skill or software</label>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input id="skill" class="field sm:flex-1" list="skill-list" x-model="v" maxlength="100" autocomplete="off" placeholder="QuickBooks, Excel, payroll">
                        <datalist id="skill-list">@foreach ($skillNames as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
                        <div class="flex gap-2"><button class="btn flex-1" x-bind:disabled="!v.trim()">Must have</button><button type="button" class="btn flex-1" x-bind:disabled="!v.trim()" x-on:click="add('preferred_skills')">Nice to have</button></div>
                    </div>
                </form>
            </div>
        </details>
    </section>
    @endif

    @if ($hasCriteria)
        <section aria-label="Results" class="space-y-4">
            <p class="text-lg font-semibold text-slate-900" role="status">{{ number_format($counts['searched']) }} CVs searched: {{ $counts['full'] }} full, {{ $counts['partial'] }} partial, {{ $counts['check'] }} to check.
                @if ($counts['still_reading'])<span class="font-normal text-amber-800">{{ $counts['still_reading'] }} more are still being read.</span>@endif
            </p>

            <div class="card p-0! sm:p-0!">
                <div class="tabs" role="tablist">
                    @foreach (['full' => 'Full match', 'partial' => 'Partial match', 'check' => 'Check manually'] as $key => $label)
                        <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="showTab('{{ $key }}')" @class(['tab', 'tab-on' => $tab === $key])>{{ $label }} <span class="count">{{ number_format($counts[$key]) }}</span></button>
                    @endforeach
                </div>

                @if ($counts[$tab])
                    <div class="toolbar">
                        @canany(['download cvs', 'shortlist'])
                            <button type="button" class="btn btn-sm" wire:click="selectAll">Select all {{ $counts[$tab] }}</button>
                            <button type="button" class="btn btn-sm" x-cloak x-show="$wire.selected.length" wire:click="clearSelection"><span x-text="'Clear (' + $wire.selected.length + ')'"></span></button>
                        @endcanany
                        @can('download cvs')
                            <button type="button" class="btn btn-sm" wire:click="downloadSelected" x-bind:disabled="!$wire.selected.length" wire:loading.attr="disabled" wire:target="downloadSelected"><x-icon name="download" class="size-4" />Download selected as ZIP</button>
                            <button type="button" class="btn btn-sm" wire:click="downloadAllFull" @disabled(! $counts['full']) wire:loading.attr="disabled" wire:target="downloadAllFull">Download all full matches as ZIP</button>
                            <button type="button" class="btn btn-sm" wire:click="exportExcel">Export to Excel</button>
                        @endcan
                        @can('delete candidates')
                            <button type="button" class="btn btn-sm btn-danger" wire:loading.attr="disabled" x-bind:disabled="!$wire.selected.length" x-on:click="if (await ask('Delete ' + $wire.selected.length + ' selected, with their CV files and notes? This cannot be undone.')) $wire.deleteSelected()"><x-icon name="trash" class="size-4" />Delete selected</button>
                        @endcan
                        @can('shortlist')
                            <span class="flex flex-wrap items-center gap-2 sm:ml-auto">
                                <label for="job" class="text-sm">Shortlist to</label>
                                <select id="job" wire:model="jobId" class="field w-44! min-h-9! py-1!">@foreach ($jobs as $job)<option value="{{ $job->id }}">{{ $job->title }}</option>@endforeach</select>
                                <button type="button" class="btn btn-sm" wire:click="shortlist" x-bind:disabled="!$wire.selected.length"><x-icon name="person-plus" class="size-4" />Add selected</button>
                                <button type="button" class="btn btn-sm" x-on:click="if ($wire.jobId) location.href = @js(url('jobs')) + '/' + $wire.jobId">Open list</button>
                            </span>
                        @endcan
                    </div>
                @endif

                <ul class="divide-y divide-slate-200" wire:loading.class="opacity-50" wire:target="run,setMode,showTab">
                    @forelse ($rows as $r)
                        <li class="row flex gap-3 p-4 sm:gap-4 sm:p-5" wire:key="{{ $r['key'] }}">
                            @canany(['download cvs', 'shortlist'])<input type="checkbox" class="mt-1.5 size-4" value="{{ $r['key'] }}" wire:model="selected" aria-label="Select {{ $r['name'] }}">@endcanany
                            <div class="min-w-0 flex-1 space-y-2.5">
                                <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                    @if ($r['candidate_id'])<a class="name text-[1.0625rem]" href="{{ route('candidate', $r['candidate_id']) }}">{{ $r['name'] ?: 'Name not found' }}</a>@else<span class="font-semibold break-all">{{ $r['name'] }}</span>@endif
                                    <span class="text-sm text-slate-700">{{ collect([$r['title'], $r['city']])->filter()->join(', ') }}</span>
                                    @if ($r['cv_status'] !== 'ready' && $r['cv_status'])<x-status :status="$r['cv_status']" />@endif
                                </div>
                                @if ($r['candidate_id'])<p class="text-sm text-slate-700">{{ $criteria['required_functions'] ? 'Years in roles involving '.collect($criteria['required_functions'])->map(fn ($s) => $functions[$s] ?? $s)->join(', ', $criteria['match_mode'] === 'any' || count($criteria['required_functions']) > 1 ? ' or ' : '') : 'Total experience' }}: <strong>{{ \App\Support\Text::months($r['months']) }}</strong></p>@endif
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach ($r['matched'] as $label)<span class="chip chip-yes">{{ $label }}</span>@endforeach
                                    @foreach ($r['unknown'] as $label)<span class="chip chip-ask">Check: {{ $label }}</span>@endforeach
                                    @foreach ($r['missing'] as $label)<span class="chip chip-no">Missing: {{ $label }}</span>@endforeach
                                </div>
                                @if ($quote = $quotes[$r['experience_id']] ?? null)
                                    <blockquote class="max-w-[75ch] text-sm text-slate-700" dir="auto">“{{ $quote->evidence }}” <span class="text-slate-600">from {{ collect([$quote->job_title, $quote->company])->filter()->join(', ') }}</span></blockquote>
                                @endif
                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                    @if ($p = $phones[$r['candidate_id']] ?? null)<span class="text-sm sm:mr-3 max-sm:basis-full"><x-phone :phone="$p->phone" :normalised="$p->phone_normalised" /></span>@endif
                                    @if ($r['uuid'])
                                        <button type="button" class="btn btn-sm" wire:click="preview('{{ $r['uuid'] }}')"><x-icon name="eye" class="size-4" />Preview</button>
                                        @can('download cvs')<a class="btn btn-sm" href="{{ route('cv.download', $r['uuid']) }}"><x-icon name="download" class="size-4" />Download</a>@endcan
                                    @endif
                                    @can('shortlist')@if ($r['candidate_id'])<button type="button" class="btn btn-sm" wire:click="shortlist('{{ $r['key'] }}')"><x-icon name="person-plus" class="size-4" />Shortlist</button>@endif @endcan
                                </div>
                            </div>
                            <div class="w-16 shrink-0 text-right">
                                <div class="text-2xl font-semibold tracking-tight text-slate-900 tabular-nums">{{ $r['score'] ?? 'N/A' }}</div>
                                <div class="text-[0.8125rem] text-slate-600">{{ $r['score'] === null ? 'not scored' : 'out of 100' }}</div>
                                @if ($r['score'] !== null)<div class="mt-1.5 h-1 rounded-full bg-slate-200" aria-hidden="true"><div class="h-1 rounded-full bg-brand" style="width: {{ $r['score'] }}%"></div></div>@endif
                            </div>
                        </li>
                    @empty
                        <li class="empty">
                            @if ($counts['searched'] === 0) There are no CVs yet. @can('upload cvs')<a class="link" href="{{ route('upload') }}">Upload CVs</a>@endcan
                            @elseif ($tab === 'full') Nobody meets every requirement. Look at the partial matches, or remove a requirement.
                            @elseif ($tab === 'partial') No partial matches.
                            @else Nothing to check by hand.
                            @endif
                        </li>
                    @endforelse
                </ul>
                @if ($pages->hasPages())<div class="border-t border-slate-200 p-4">{{ $pages->links() }}</div>@endif
            </div>
            <p class="hint">The score only helps you decide what to read first. Nobody is rejected or contacted automatically.</p>
        </section>

        <form class="card flex flex-wrap items-end gap-3" wire:submit="save">
            <div class="min-w-60 flex-1"><label class="field-label" for="saveName">Save this search to run again when new CVs arrive</label><input id="saveName" wire:model="saveName" class="field" maxlength="100" placeholder="Name, such as Accounts officer Lahore">@error('saveName')<p class="error">{{ $message }}</p>@enderror</div>
            <button class="btn">Save search</button>
        </form>
    @endif

    @if ($saved->isNotEmpty())
        <section class="card">
            <h2 class="mb-2">Saved searches</h2>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($saved as $search)
                    <li class="flex flex-wrap items-center gap-3 py-2" wire:key="s{{ $search->id }}">
                        <a class="link" href="{{ route('search', ['saved' => $search->id]) }}">{{ $search->name }}</a>
                        <span class="min-w-0 flex-1 truncate text-slate-600" dir="auto">{{ $search->query_text }}</span>
                        <span class="text-slate-600">{{ $search->result_counts['full'] ?? 0 }} full last time</span>
                        <button type="button" class="btn btn-sm" wire:click="deleteSaved({{ $search->id }})" wire:ask="Delete this saved search?">Delete</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($previewCv)
        <div class="fixed inset-0 z-40 flex items-center justify-center bg-navy/60 p-3" role="dialog" aria-modal="true" aria-label="CV preview" x-data x-init="$refs.close.focus()" x-trap.noscroll="true" @keydown.escape.window="$wire.set('previewUuid', null)" @click.self="$wire.set('previewUuid', null)">
            <div class="max-h-full w-full max-w-4xl overflow-auto rounded-2xl bg-white p-4 shadow-2xl sm:p-5">
                <div class="mb-3 flex items-center gap-3">
                    <h2 class="min-w-0 flex-1 truncate">{{ $previewCv->candidate?->displayName() ?? $previewCv->original_name }}</h2>
                    <button type="button" class="btn btn-sm" x-ref="close" wire:click="$set('previewUuid', null)">Close</button>
                </div>
                <x-cv-viewer :cv="$previewCv" />
            </div>
        </div>
    @endif
</div>
