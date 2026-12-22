<div class="space-y-6">
    <h1>Dashboard</h1>
    <form action="{{ route('search') }}" method="GET" class="card">
        <label for="q" class="mb-2 block font-semibold">Describe the person you need</label>
        <div class="flex flex-wrap gap-3">
            <input id="q" name="q" required maxlength="1000" dir="auto" class="field min-w-60 flex-1 text-base!" placeholder="Accounts, HR and Purchasing experience, minimum 2 years">
            <button class="btn btn-primary px-6!">Search</button>
        </div>
    </form>

    @can('manage settings')
        @unless (\App\Support\AiKey::get())
            <section class="card" aria-label="Turn on AI">
                <h2>Turn on AI</h2>
                <p class="hint mb-4 mt-1">Paste a key here and CVs are read by AI, which is more accurate than Basic mode. You can change it later in Settings, under AI.</p>
                <livewire:ai-key-form />
            </section>
        @endunless
    @endcan

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        @foreach ($stats as [$label, $n, $url])
            <a href="{{ $url }}" class="card hover:border-brand"><span class="block text-sm text-slate-600">{{ $label }}</span><span class="mt-1 block text-3xl font-semibold text-slate-900">{{ number_format($n) }}</span></a>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card">
            <h2>People by job function</h2>
            <p class="hint mb-3">Someone who did several kinds of work is counted in each.</p>
            @forelse ($byFunction as $f)
                <a href="{{ route('candidates', ['function' => $f->slug]) }}" class="group grid grid-cols-[7rem_1fr_2.5rem] sm:grid-cols-[8rem_1fr_3rem] items-center gap-3 rounded py-1.5 text-sm">
                    <span class="group-hover:underline">{{ $f->name }}</span>
                    <span class="h-3 rounded-r bg-brand" style="width: {{ max(1, $f->n / $byFunction->max('n') * 100) }}%"></span>
                    <span class="text-right font-medium">{{ number_format($f->n) }}</span>
                </a>
            @empty
                <p class="hint">No CVs have been read yet. @can('upload cvs')<a class="link" href="{{ route('upload') }}">Upload CVs</a>@endcan</p>
            @endforelse
        </section>
        <div class="space-y-6">
            <section class="card">
                <h2 class="mb-2">Recent imports</h2>
                @if ($imports->isEmpty())<p class="hint">No imports yet.</p>@else @include('livewire.partials.imports') @endif
            </section>
            <section class="card">
                <h2 class="mb-2">Your recent searches</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    @forelse ($searches as $search)
                        <li class="flex items-center gap-3 py-2.5"><a class="link min-w-0 flex-1 truncate" dir="auto" href="{{ route('search', ['saved' => $search->id]) }}">{{ $search->query_text }}</a><span class="text-slate-600">{{ $search->result_counts['full'] ?? 0 }} full</span></li>
                    @empty
                        <li class="hint">Your searches will appear here.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</div>
