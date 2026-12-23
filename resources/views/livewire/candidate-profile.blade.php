@php($months = fn ($m) => \App\Support\Text::months($m))
<div class="space-y-6">
    <div class="flex flex-wrap items-start gap-3">
        <div class="min-w-0 flex-1 max-sm:basis-full">
            <h1>{{ $candidate->displayName() }}</h1>
            <p class="mt-1 text-slate-700">{{ collect([$candidate->current_title, $candidate->city])->filter()->join(', ') }}</p>
        </div>
        @if ($cv)@can('download', $cv)<a class="btn" href="{{ route('cv.download', $cv) }}"><x-icon name="download" class="size-4" />Download CV</a>@endcan @endif
        @can('update', $candidate)
            @if (! $editing)<button type="button" class="btn btn-primary" wire:click="edit"><x-icon name="edit" class="size-4" />Edit details</button>@endif
        @endcan
    </div>

    @if ($cv && $cv->status !== 'ready')
        <div class="notice flex flex-wrap items-center gap-3" role="status" @if (! in_array($cv->status, \App\Models\CvFile::FINISHED, true)) wire:poll.3s @endif>
            <span class="flex-1"><strong>{{ \App\Models\CvFile::STATUS_LABELS[$cv->status] }}.</strong> {{ $cv->error_message }}</span>
            @can('update', $candidate)@if ($cv->status === 'needs_review')<button type="button" class="btn btn-sm" wire:click="markReviewed">I have checked it</button>@endif @endcan
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="max-lg:order-last lg:sticky lg:top-24 lg:self-start" aria-label="CV">
            @if ($files->count() > 1)
                <label class="field-label" for="cvId">CV file</label>
                <select id="cvId" class="field mb-3" wire:model.live="cvId">@foreach ($files as $f)<option value="{{ $f->id }}">{{ $f->original_name }} ({{ $f->created_at->format('j M Y') }})</option>@endforeach</select>
            @endif
            <div wire:key="cv-{{ $cv?->id }}" wire:ignore><x-cv-viewer :cv="$cv" /></div>
        </section>

        <div class="space-y-6">
            @if ($editing)
                <form class="card space-y-4" wire:submit="save">
                    <h2>Edit details</h2>
                    <p class="hint">Your corrections are kept even if the CV is read again.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach (['full_name' => 'Full name', 'current_title' => 'Current title', 'email' => 'Email', 'phone' => 'Phone', 'city' => 'City'] as $field => $label)
                            <div><label class="field-label" for="f-{{ $field }}">{{ $label }}</label><input id="f-{{ $field }}" class="field" wire:model="form.{{ $field }}">@error("form.$field")<p class="error">{{ $message }}</p>@enderror</div>
                        @endforeach
                        <div><label class="field-label" for="f-cat">Category</label><select id="f-cat" class="field" wire:model="form.category_id"><option value="">No category</option>@foreach ($categories as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
                    </div>
                    <div><label class="field-label" for="f-sum">Summary</label><textarea id="f-sum" rows="3" class="field" wire:model="form.summary"></textarea></div>

                    <h3 class="font-semibold">Work experience</h3>
                    @foreach ($form['experiences'] as $i => $e)
                        <fieldset class="space-y-3 rounded-lg border border-slate-200 p-3" wire:key="e{{ $i }}">
                            <legend class="px-1 text-sm font-medium">Job {{ $i + 1 }}</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div><label class="field-label" for="e{{ $i }}t">Job title</label><input id="e{{ $i }}t" class="field" wire:model="form.experiences.{{ $i }}.job_title">@error("form.experiences.$i.job_title")<p class="error">{{ $message }}</p>@enderror</div>
                                <div><label class="field-label" for="e{{ $i }}c">Company</label><input id="e{{ $i }}c" class="field" wire:model="form.experiences.{{ $i }}.company"></div>
                                <div><label class="field-label" for="e{{ $i }}s">Start month</label><input id="e{{ $i }}s" type="month" class="field" wire:model="form.experiences.{{ $i }}.start_date">@error("form.experiences.$i.start_date")<p class="error">{{ $message }}</p>@enderror</div>
                                <div><label class="field-label" for="e{{ $i }}n">End month</label><input id="e{{ $i }}n" type="month" class="field" wire:model="form.experiences.{{ $i }}.end_date" x-bind:disabled="$wire.form.experiences[{{ $i }}]?.is_current">@error("form.experiences.$i.end_date")<p class="error">{{ $message }}</p>@enderror</div>
                            </div>
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.experiences.{{ $i }}.is_current"> Still works here</label>
                            <div class="flex flex-wrap gap-x-4 gap-y-1.5" role="group" aria-label="Job functions">
                                @foreach ($functions as $slug => $name)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" value="{{ $slug }}" wire:model="form.experiences.{{ $i }}.functions"> {{ $name }}</label>@endforeach
                            </div>
                            <div><label class="field-label" for="e{{ $i }}r">Responsibilities, one on each line</label><textarea id="e{{ $i }}r" rows="3" class="field" wire:model="form.experiences.{{ $i }}.responsibilities"></textarea></div>
                            <button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('experiences', {{ $i }})">Remove this job</button>
                        </fieldset>
                    @endforeach
                    <button type="button" class="btn btn-sm" wire:click="addExperience">Add a job</button>

                    <h3 class="font-semibold">Education</h3>
                    @foreach ($form['educations'] as $i => $e)
                        <div class="grid gap-2 sm:grid-cols-[2fr_2fr_1fr_auto]" wire:key="d{{ $i }}">
                            <div><input class="field" placeholder="Degree" aria-label="Degree" wire:model="form.educations.{{ $i }}.degree">@error("form.educations.$i.degree")<p class="error">{{ $message }}</p>@enderror</div>
                            <input class="field" placeholder="Institute" aria-label="Institute" wire:model="form.educations.{{ $i }}.institute">
                            <input class="field" placeholder="Year" aria-label="Year" wire:model="form.educations.{{ $i }}.year">
                            <button type="button" class="btn btn-sm btn-danger" wire:click="removeRow('educations', {{ $i }})">Remove</button>
                        </div>
                    @endforeach
                    <button type="button" class="btn btn-sm" wire:click="addEducation">Add education</button>

                    <div><label class="field-label" for="f-skills">Skills and software, separated by commas</label><textarea id="f-skills" rows="3" class="field" wire:model="form.skills"></textarea></div>
                    <div><label class="field-label" for="f-cert">Certifications, one on each line</label><textarea id="f-cert" rows="2" class="field" wire:model="form.certifications"></textarea></div>
                    <div class="flex gap-2"><button class="btn btn-primary"><x-icon name="check" class="size-4" />Save changes</button><button type="button" class="btn" wire:click="$set('editing', false)">Cancel</button></div>
                </form>
            @else
                <section class="card space-y-4">
                    <dl class="grid gap-x-4 gap-y-3 text-sm sm:grid-cols-2">
                        @foreach (['Email' => $candidate->email, 'Phone' => $candidate->phone, 'City' => $candidate->city, 'Category' => $candidate->category?->name, 'Total experience' => $months($candidate->total_experience_months), 'Languages' => collect($candidate->languages)->join(', ')] as $label => $value)
                            <div><dt class="mb-0.5 text-slate-600">{{ $label }}</dt><dd class="font-medium break-words text-slate-900">@if ($label === 'Phone' && $value)<x-phone :phone="$value" :normalised="$candidate->phone_normalised" />@elseif ($label === 'Email' && $value)<a class="link" href="mailto:{{ $value }}">{{ $value }}</a>@else{!! $value ? e($value) : '<span class="font-normal text-slate-600">Not found</span>' !!}@endif</dd></div>
                        @endforeach
                    </dl>
                    @if ($candidate->summary)<p class="text-sm" dir="auto">{{ $candidate->summary }}</p>@endif
                    @if ($candidate->manually_edited_fields)<p class="hint">Corrected by HR: {{ collect($candidate->manually_edited_fields)->map(fn ($f) => str_replace('_', ' ', $f))->join(', ') }}</p>@endif
                </section>

                <section class="card">
                    <h2 class="mb-4">Work experience</h2>
                    <ol class="space-y-5">
                        @forelse ($candidate->experiences as $e)
                            <li class="relative pl-6 before:absolute before:left-1 before:top-2 before:size-2.5 before:rounded-full before:bg-brand after:absolute after:-bottom-5 after:left-[0.55rem] after:top-5 after:w-px after:bg-slate-300 last:after:hidden">
                                <p class="font-semibold text-slate-900">{{ $e->job_title }}</p>
                                <p class="text-sm text-slate-700">{{ $e->company }}</p>
                                <p class="text-sm text-slate-600">
                                    @if ($e->start_date){{ $e->start_date->format('M Y') }} to {{ $e->is_current ? 'now' : ($e->end_date?->format('M Y') ?? 'unknown') }}, @endif{{ $months(app(\App\Services\ExperienceCalculator::class)->calculate([['start' => $e->start_date, 'end' => $e->end_date, 'current' => $e->is_current]])['months']) }}
                                </p>
                                <div class="mt-1.5 flex flex-wrap gap-1.5">@foreach ($e->functions as $f)<span class="chip chip-brand">{{ $f->name }}</span>@endforeach</div>
                                @if ($e->responsibilities)<ul class="mt-2 list-disc space-y-0.5 pl-5 text-sm">@foreach ($e->responsibilities as $r)<li dir="auto">{{ $r }}</li>@endforeach</ul>@endif
                                @if ($e->evidence && ! in_array($e->evidence, $e->responsibilities ?? [], true))<blockquote class="mt-2 text-sm text-slate-600" dir="auto">“{{ $e->evidence }}”</blockquote>@endif
                            </li>
                        @empty
                            <li class="hint">No work experience was found. Open the CV and add it with Edit details.</li>
                        @endforelse
                    </ol>
                </section>

                <section class="card space-y-4 text-sm">
                    <div><h2 class="mb-2">Skills and software</h2><div class="flex flex-wrap gap-1.5">@forelse ($candidate->skills as $skill)<span class="chip chip-no">{{ $skill->name }}</span>@empty<span class="hint">None found.</span>@endforelse</div></div>
                    <div><h2 class="mb-1">Education</h2>@forelse ($candidate->educations as $e)<p>{{ collect([$e->degree, $e->institute, $e->year])->filter()->join(', ') }}</p>@empty<p class="hint">None found.</p>@endforelse</div>
                    @if ($candidate->certifications->isNotEmpty())<div><h2 class="mb-1">Certifications</h2>@foreach ($candidate->certifications as $c)<p>{{ $c->name }}</p>@endforeach</div>@endif
                </section>
            @endif

            <section class="card space-y-3">
                <h2>Jobs and shortlists</h2>
                @forelse ($candidate->applications as $a)
                    <div class="flex flex-wrap items-center gap-3 text-sm" wire:key="a{{ $a->id }}">
                        <a class="link flex-1" href="{{ route('job', $a->jobOpening) }}">{{ $a->jobOpening->title }}</a>
                        @can('shortlist')
                            <select class="field w-40!" aria-label="Stage for {{ $a->jobOpening->title }}" wire:change="setStage({{ $a->id }}, $event.target.value)">@foreach (\App\Models\JobApplication::STAGES as $key => $label)<option value="{{ $key }}" @selected($a->stage === $key)>{{ $label }}</option>@endforeach</select>
                        @else<span>{{ \App\Models\JobApplication::STAGES[$a->stage] }}</span>@endcan
                    </div>
                @empty
                    <p class="hint">Not on any list yet.</p>
                @endforelse
                @can('shortlist')
                    @if ($jobs->isNotEmpty())
                        <form class="flex gap-2" wire:submit="addToJob"><select class="field" wire:model="jobId" required aria-label="Job or shortlist"><option value="">Choose a job or shortlist</option>@foreach ($jobs as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach</select><button class="btn">Add</button></form>
                    @endif
                @endcan
            </section>

            <section class="card space-y-3">
                <h2>Notes</h2>
                @can('shortlist')
                    <form wire:submit="addNote" class="space-y-2"><label class="sr-only" for="note">New note</label><textarea id="note" rows="2" class="field" wire:model="note" placeholder="Write a note for your team"></textarea>@error('note')<p class="error">{{ $message }}</p>@enderror<button class="btn btn-sm"><x-icon name="plus" class="size-4" />Add note</button></form>
                @endcan
                @forelse ($candidate->notes as $n)
                    <div class="border-t border-slate-100 pt-2 text-sm" wire:key="n{{ $n->id }}"><p class="whitespace-pre-wrap" dir="auto">{{ $n->body }}</p><p class="mt-1 text-slate-600">{{ $n->user?->name ?? 'Former user' }}, {{ $n->created_at->format('j M Y, g:i a') }} @if ($n->user_id === auth()->id() || auth()->user()->hasRole('Admin'))<button type="button" class="link ml-2" wire:click="deleteNote({{ $n->id }})" wire:ask="Delete this note?">Delete</button>@endif</p></div>
                @empty
                    <p class="hint">No notes yet.</p>
                @endforelse
            </section>

            @can('update', $candidate)
                <section class="flex flex-wrap gap-2">
                    @if ($cv)<button type="button" class="btn btn-sm" wire:click="reanalyse"><x-icon name="refresh" class="size-4" />Read CV again</button>@endif
                    @can('delete', $candidate)<button type="button" class="btn btn-sm btn-danger" wire:click="delete" wire:ask="Delete this person, their CV files and all notes? This cannot be undone."><x-icon name="trash" class="size-4" />Delete candidate</button>@endcan
                </section>
            @endcan
        </div>
    </div>
</div>
