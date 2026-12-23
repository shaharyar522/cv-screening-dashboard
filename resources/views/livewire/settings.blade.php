<div class="space-y-6">
    <h1>Settings</h1>
    <div class="tabs px-0!" role="tablist">
        @foreach (\App\Livewire\Settings::TABS as $key => $label)<button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['tab', 'tab-on' => $tab === $key]) wire:click="show('{{ $key }}')">{{ $label }}</button>@endforeach
    </div>

    @if ($tab === 'users')
        <form class="card space-y-3" wire:submit="saveUser">
            <h2>{{ $user['id'] ? 'Edit user' : 'New user' }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div><label class="field-label" for="u-name">Name</label><input id="u-name" class="field" wire:model="user.name">@error('user.name')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="u-email">Email</label><input id="u-email" type="email" class="field" wire:model="user.email" autocomplete="off">@error('user.email')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="u-pass">{{ $user['id'] ? 'New password (optional)' : 'Password' }}</label><input id="u-pass" type="password" class="field" wire:model="user.password" autocomplete="new-password">@error('user.password')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="field-label" for="u-role">Role</label><select id="u-role" class="field" wire:model="user.role"><option>Admin</option><option>HR</option><option>Manager</option><option>Viewer</option></select>@error('user.role')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
            <p class="hint">HR can upload, edit, shortlist and download. A Manager can search, shortlist and download. A Viewer can only search and look.</p>
            <div class="flex gap-2"><button class="btn btn-primary"><x-icon :name="$user['id'] ? 'check' : 'plus'" class="size-4" />{{ $user['id'] ? 'Save user' : 'Create user' }}</button>@if ($user['id'])<button type="button" class="btn" wire:click="newUser">Cancel</button>@endif</div>
        </form>
        <section class="card overflow-x-auto p-0! sm:p-0!"><table class="table stack w-full sm:min-w-xl"><thead class="bg-slate-50"><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead><tbody>
            @foreach ($users as $u)<tr wire:key="u{{ $u->id }}"><td class="font-medium">{{ $u->name }}</td><td data-label="Email" class="break-all">{{ $u->email }}</td><td data-label="Role">{{ $u->roles->pluck('name')->join(', ') }}</td><td data-label="Status"><span @class(['chip', 'chip-yes' => $u->is_active, 'chip-no' => ! $u->is_active])>{{ $u->is_active ? 'Active' : 'Switched off' }}</span></td><td class="text-right whitespace-nowrap"><button type="button" class="btn btn-sm" wire:click="editUser({{ $u->id }})">Edit</button> <button type="button" class="btn btn-sm" wire:click="toggleUser({{ $u->id }})">{{ $u->is_active ? 'Switch off' : 'Switch on' }}</button></td></tr>@endforeach
        </tbody></table></section>
    @elseif ($tab === 'functions')
        <section class="card space-y-3">
            <p>These words tell the system which kind of work a CV describes. Whole words and phrases are matched. After changing them, apply them to the CVs you already have.</p>
            <div class="flex flex-wrap items-end gap-3">
                <form class="flex items-end gap-2" wire:submit="addFunction"><div><label class="field-label" for="fname">New job function</label><input id="fname" class="field" wire:model="functionName">@error('functionName')<p class="error">{{ $message }}</p>@enderror</div><button class="btn">Add function</button></form>
                <button type="button" class="btn btn-primary" wire:click="applyDictionary">Apply to saved CVs</button>
            </div>
        </section>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($functions as $f)
                <section class="card" wire:key="fn{{ $f->id }}"><h2 class="mb-2">{{ $f->name }}</h2>
                    <div class="flex flex-wrap gap-1.5">@foreach ($f->synonyms as $s)<span class="chip chip-no" wire:key="t{{ $s->id }}">{{ $s->term }}<button type="button" class="rounded-full p-0.5 hover:bg-white" wire:click="removeTerm({{ $s->id }})" aria-label="Remove {{ $s->term }}"><x-icon name="x" class="size-3" /></button></span>@endforeach</div>
                    <form class="mt-3 flex gap-2" wire:submit="addTerm({{ $f->id }})"><input class="field" wire:model="newTerms.{{ $f->id }}" aria-label="New word for {{ $f->name }}" placeholder="New word or phrase"><button class="btn">Add</button></form>
                </section>
            @endforeach
        </div>
    @elseif ($tab === 'categories')
        <section class="card space-y-3">
            <form class="flex flex-wrap items-end gap-2" wire:submit="addCategory"><div><label class="field-label" for="cname">New category</label><input id="cname" class="field" wire:model="categoryName">@error('categoryName')<p class="error">{{ $message }}</p>@enderror</div><button class="btn">Add</button></form>
            <ul class="divide-y divide-slate-100">@foreach ($categories as $c)<li class="flex flex-wrap items-center gap-3 py-2 text-sm" wire:key="cat{{ $c->id }}"><input class="field max-w-xs" value="{{ $c->name }}" wire:change="renameCategory({{ $c->id }}, $event.target.value)" aria-label="Name of {{ $c->name }}"><span class="flex-1 text-slate-600">{{ $c->candidates_count }} candidates</span><button type="button" class="btn btn-sm btn-danger" wire:click="deleteCategory({{ $c->id }})" wire:ask="Delete this category? The candidates are kept, without a category.">Delete</button></li>@endforeach</ul>
        </section>
    @elseif ($tab === 'weights')
        <form class="card max-w-xl space-y-3" wire:submit="saveWeights">
            <p class="hint">Parts that a search does not ask for are left out, and the rest are scaled to 100.</p>
            @foreach (['functions' => 'Required functions', 'years' => 'Years of experience', 'required_skills' => 'Required skills', 'preferred_skills' => 'Preferred skills', 'education' => 'Education', 'city' => 'Location'] as $key => $label)
                <div class="flex items-center gap-3"><label class="flex-1 text-sm font-medium" for="w-{{ $key }}">{{ $label }}</label><input id="w-{{ $key }}" type="number" min="0" max="100" class="field w-24!" wire:model="weights.{{ $key }}"></div>@error("weights.$key")<p class="error">{{ $message }}</p>@enderror
            @endforeach
            <button class="btn btn-primary">Save weights</button>
        </form>
    @elseif ($tab === 'ai')
        <section class="card max-w-3xl space-y-3">
            <h2>AI reading</h2>
            <p>Status: <strong>{{ $aiReason === null ? 'On' : "Basic mode. $aiReason" }}</strong></p>
            <div class="notice"><strong>Privacy notice.</strong> When AI is on, the text of each CV and of each search is sent to Anthropic, the AI provider, to be read. Lines labelled with date of birth, gender, religion, marital status or nationality are removed first. CV files themselves are not sent. Make sure your privacy notice to applicants covers this.</div>
            <livewire:ai-key-form />
            <form wire:submit="saveAi" class="space-y-3 border-t border-slate-200 pt-4">
                <label class="flex items-center gap-2"><input type="checkbox" class="size-4" wire:model="aiEnabled"> Use AI to read CVs and understand searches</label>
                <div class="max-w-xl"><label class="field-label" for="ai-model">AI model</label>
                    <select id="ai-model" class="field" wire:model="aiModel"><option value="">Default ({{ config('cv.ai.model_extraction') }})</option>@foreach (config('cv.ai.models') as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select>@error('aiModel')<p class="error">{{ $message }}</p>@enderror</div>
                <button class="btn btn-primary">Save</button>
            </form>
            @if ($aiReason === null && $basicCount)<button type="button" class="btn" wire:click="reanalyseBasic" wire:ask="Read {{ $basicCount }} CVs again with AI? This uses tokens for each CV.">Read {{ $basicCount }} Basic mode CVs again with AI</button>@endif
        </section>
        <section class="card max-w-3xl overflow-x-auto p-0! sm:p-0!"><h2 class="px-4 pt-4">Monthly use</h2><table class="table stack mt-2 w-full"><thead class="bg-slate-50"><tr><th scope="col">Month</th><th scope="col">Model</th><th scope="col">Requests</th><th scope="col">Tokens in</th><th scope="col">Tokens out</th></tr></thead><tbody>
            @forelse ($usage as $u)<tr><td class="font-medium">{{ $u->month }}</td><td data-label="Model">{{ $u->model }}</td><td data-label="Requests">{{ number_format($u->calls) }}</td><td data-label="Tokens in">{{ number_format($u->input) }}</td><td data-label="Tokens out">{{ number_format($u->output) }}</td></tr>@empty<tr><td colspan="5" class="text-slate-600">AI has not been used yet.</td></tr>@endforelse
        </tbody></table></section>
    @elseif ($tab === 'limits')
        <form class="card max-w-xl space-y-3" wire:submit="saveLimits">
            @foreach (['max_cv_mb' => 'Largest CV (MB)', 'max_files' => 'Separate files in one upload', 'max_zip_mb' => 'Largest ZIP (MB)', 'max_zip_files' => 'Files in one ZIP', 'max_extracted_mb' => 'Total size after unpacking a ZIP (MB)'] as $key => $label)
                <div class="flex items-center gap-3"><label class="flex-1 text-sm font-medium" for="l-{{ $key }}">{{ $label }}</label><input id="l-{{ $key }}" type="number" min="1" class="field w-28!" wire:model="limits.{{ $key }}"></div>@error("limits.$key")<p class="error">{{ $message }}</p>@enderror
            @endforeach
            <button class="btn btn-primary">Save limits</button>
        </form>
    @elseif ($tab === 'retention')
        <form class="card max-w-xl space-y-3" wire:submit="saveRetention" wire:ask="Save this rule? If it is more than 0, older candidates and their files are deleted for good every night.">
            <label class="field-label" for="ret">Delete candidates automatically after this many months</label>
            <input id="ret" type="number" min="0" max="120" class="field w-28!" wire:model="retention">@error('retention')<p class="error">{{ $message }}</p>@enderror
            <p class="hint">0 means never. Deletion runs at night and removes the CV files, details and notes. It cannot be undone.</p>
            <button class="btn btn-primary">Save</button>
        </form>
    @elseif ($logs)
        <section class="card overflow-x-auto p-0! sm:p-0!"><table class="table stack w-full sm:min-w-xl"><thead class="bg-slate-50"><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">Action</th><th scope="col">Record</th><th scope="col">Details</th></tr></thead><tbody>
            @foreach ($logs as $l)<tr wire:key="l{{ $l->id }}"><td class="whitespace-nowrap">{{ $l->created_at->format('j M Y, g:i a') }}</td><td data-label="Who">{{ $l->user?->name ?? 'System' }}</td><td data-label="Action" @class(['font-medium', 'text-red-700' => $l->action === 'Failed sign-in'])>{{ $l->action }}</td><td data-label="Record">{{ $l->subject_type ? "$l->subject_type $l->subject_id" : '' }}</td><td data-label="Details">{{ $l->details }}</td></tr>@endforeach
        </tbody></table>@if ($logs->hasPages())<div class="border-t border-slate-200 p-4">{{ $logs->links() }}</div>@endif</section>
    @endif
</div>
