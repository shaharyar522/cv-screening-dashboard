<div class="space-y-6">
    <h1 class="sr-only">Dashboard</h1>

    <form action="{{ route('search') }}" method="GET" class="hero on-dark">
        <label for="q" class="block text-2xl/8 font-semibold tracking-tight sm:text-[1.75rem]/9">Who do you need?</label>
        <div class="mt-5 flex flex-col gap-3 sm:flex-row">
            <input id="q" name="q" required maxlength="1000" dir="auto" class="field sm:flex-1" placeholder="Accounts and HR experience, minimum 2 years">
            <button class="btn btn-primary"><x-icon name="search" class="size-5" />Search CVs</button>
        </div>
        <p class="mt-3 text-sm text-slate-300">Write in English, Urdu or Roman Urdu.</p>
    </form>

    @if ($empty)
        <section class="card" aria-label="How to start">
            <h2>Start here</h2>
            <ol class="mt-5 grid gap-6 md:grid-cols-3 md:gap-8">
                @foreach ([
                    ['Upload your CVs', 'A ZIP with all the CVs, or separate PDF, Word and picture files.'],
                    ['Write who you need', 'For example: accounts and HR, minimum 2 years. You see who matches and why.'],
                    ['Call and download', 'The people you shortlist get their own list, with phone numbers and one ZIP of their CVs.'],
                ] as $i => [$step, $text])
                    <li class="flex gap-4"><span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-soft font-semibold text-brand-dark" aria-hidden="true">{{ $i + 1 }}</span><div><p class="font-semibold text-slate-900">{{ $step }}</p><p class="mt-1 text-sm text-slate-600">{{ $text }}</p></div></li>
                @endforeach
            </ol>
            @can('upload cvs')<a class="btn btn-primary mt-7" href="{{ route('upload') }}"><x-icon name="upload" class="size-4" />Upload CVs</a>
            @else<p class="hint mt-6">HR has not uploaded any CVs yet.</p>@endcan
        </section>
    @else
        <dl class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            @foreach ($stats as [$label, $n, $url, $icon])
                <div class="card relative flex items-start justify-between gap-2 p-4! transition-colors hover:border-brand/50 sm:p-5!"><div><dt class="text-sm text-slate-600"><a class="after:absolute after:inset-0 after:rounded-2xl" href="{{ $url }}">{{ $label }}</a></dt><dd class="mt-1 text-3xl font-semibold tracking-tight text-slate-900">{{ number_format($n) }}</dd></div>
                    <x-icon :name="$icon" @class(['size-6 max-sm:hidden', 'text-amber-600' => $icon === 'alert' && $n, 'text-slate-400' => $icon !== 'alert' || ! $n]) /></div>
            @endforeach
        </dl>
    @endif

    @can('manage settings')
        @unless (\App\Support\AiKey::get())
            <details class="card group p-0! sm:p-0!">
                <summary class="flex list-none flex-wrap items-center gap-x-4 gap-y-3 rounded-xl p-5 sm:px-6 [&::-webkit-details-marker]:hidden">
                    <span class="min-w-0 flex-1 basis-60"><span class="block font-semibold text-slate-900">Read CVs more accurately with AI</span><span class="hint mt-0.5 block">The system is in Basic mode. Paste a Claude API key to turn AI on.</span></span>
                    <span class="btn btn-sm"><span class="group-open:hidden">Turn on AI</span><span class="hidden group-open:inline">Close</span></span>
                </summary>
                <div class="border-t border-slate-200 p-5 sm:p-6"><livewire:ai-key-form /></div>
            </details>
        @endunless
    @endcan

    @unless ($empty)
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
            <div class="min-w-0 space-y-6">
                <section class="card">
                    <div class="mb-3 flex items-baseline justify-between gap-3"><h2>Shortlists</h2><a class="link text-sm" href="{{ route('jobs') }}">All lists</a></div>
                    <ul class="divide-y divide-slate-100">
                        @forelse ($lists as $job)
                            <li class="relative flex items-center gap-4 py-3">
                                <div class="min-w-0 flex-1"><a class="name block truncate after:absolute after:inset-0" href="{{ route('job', $job) }}">{{ $job->title }}</a>
                                    <p class="text-sm text-slate-600">{{ collect(\App\Models\JobApplication::STAGES)->map(fn ($label, $stage) => ($n = $job->stages[$stage] ?? 0) ? $n.' '.strtolower($label) : null)->filter()->join(', ') ?: 'Nobody yet' }}</p></div>
                                <span class="text-xl font-semibold text-slate-900 tabular-nums">{{ $job->applications_count }}<span class="sr-only"> people</span></span>
                            </li>
                        @empty
                            <li class="hint py-2">Search for someone and shortlist them. Each list appears here.</li>
                        @endforelse
                    </ul>
                </section>
                <section class="card">
                    <h2>People by kind of work</h2>
                    <p class="hint mt-1 mb-4">Someone who did several kinds of work is counted in each.</p>
                    @foreach ($byFunction as $f)
                        <a href="{{ route('candidates', ['function' => $f->slug]) }}" class="group -mx-2 grid grid-cols-[7.5rem_1fr_2.5rem] items-center gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50" title="Show the {{ $f->n }} people who did {{ $f->name }}">
                            <span class="truncate group-hover:text-brand">{{ $f->name }}</span>
                            <span class="h-2.5 rounded-r bg-brand" style="width: {{ max(1, $f->n / $byFunction->max('n') * 100) }}%"></span>
                            <span class="text-right font-medium text-slate-900 tabular-nums">{{ number_format($f->n) }}</span>
                        </a>
                    @endforeach
                </section>
            </div>
            <div class="min-w-0 space-y-6">
                <section class="card">
                    <h2 class="mb-2">Recent imports</h2>
                    @if ($imports->isEmpty())<p class="hint">No imports yet.</p>@else @include('livewire.partials.imports') @endif
                </section>
                <section class="card">
                    <h2 class="mb-2">Your recent searches</h2>
                    <ul class="divide-y divide-slate-100 text-sm">
                        @forelse ($searches as $search)
                            <li class="flex items-center gap-3 py-3"><a class="link min-w-0 flex-1 truncate" dir="auto" href="{{ route('search', ['saved' => $search->id]) }}">{{ $search->query_text }}</a><span class="whitespace-nowrap text-slate-600">{{ $search->result_counts['full'] ?? 0 }} full</span></li>
                        @empty
                            <li class="hint py-2">Your searches will appear here.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    @endunless
</div>
