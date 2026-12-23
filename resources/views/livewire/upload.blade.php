@php($size = fn ($b) => $b < 1048576 ? max(1, round($b / 1024)).' KB' : number_format($b / 1048576, 1).' MB')
<div class="space-y-6" x-data="uploader({ url: @js(route('uploads.chunk')), token: @js(csrf_token()), chunk: {{ config('cv.chunk_bytes') }}, maxCv: {{ $limits['max_cv_mb'] * 1048576 }}, maxZip: {{ $limits['max_zip_mb'] * 1048576 }} })">
    <div>
        <h1>Upload CVs</h1>
        <p class="hint mt-1">Choose either way, or use both. Nothing is imported until you press Start import.</p>
    </div>

    <div class="grid gap-5 md:grid-cols-2">
        @foreach ([
            ['zip', 'folder', 'Upload ZIP', "One or more ZIP files, with or without folders inside. Up to {$limits['max_zip_mb']} MB each.", '.zip,.pdf,.doc,.docx,.jpg,.jpeg,.png', 'Choose ZIP'],
            ['files', 'file', 'Upload separate files', "One CV or many together: PDF, DOC, DOCX, JPG or PNG. Up to {$limits['max_cv_mb']} MB each, {$limits['max_files']} at a time.", '.pdf,.doc,.docx,.jpg,.jpeg,.png,.zip', 'Choose CVs'],
        ] as [$id, $icon, $title, $text, $accept, $button])
            <section class="card border-2! border-dashed! border-slate-300! py-9! text-center transition-colors" :class="over === '{{ $id }}' && 'border-brand! bg-brand-soft!'" @dragover.prevent="over = '{{ $id }}'" @dragleave="over = null" @drop.prevent="over = null; add($event.dataTransfer.files)">
                <span class="tone tone-info mx-auto size-14"><x-icon :name="$icon" class="size-7" /></span>
                <h2 class="mt-4">{{ $title }}</h2>
                <p class="hint mx-auto mt-1 max-w-sm">{{ $text }}</p>
                <input type="file" multiple accept="{{ $accept }}" class="hidden" x-ref="{{ $id }}" @change="add($event.target.files); $event.target.value = ''" aria-label="{{ $title }}">
                <button type="button" class="btn btn-primary mt-4" @click="$refs.{{ $id }}.click()">{{ $button }}</button>
                <p class="hint mt-2">or drop here</p>
            </section>
        @endforeach
    </div>

    <section class="card" x-cloak x-show="items.length" aria-live="polite">
        <h2 class="mb-3">Uploading</h2>
        <ul class="divide-y divide-slate-100">
            <template x-for="item in items" :key="item.key">
                <li class="flex flex-wrap items-center gap-3 py-2 text-sm">
                    <span class="min-w-0 flex-1 truncate" x-text="item.name"></span>
                    <span class="text-slate-600" x-text="size(item.size)"></span>
                    <progress x-show="item.state !== 'failed'" class="h-2 w-32 accent-brand" max="100" :value="Math.round(item.sent / item.size * 100)" :aria-label="'Upload progress for ' + item.name"></progress>
                    <button type="button" x-show="item.state === 'failed'" class="btn btn-sm" @click="retry(item)">Try again</button>
                    <button type="button" class="btn btn-sm" @click="forget(item)">Remove</button>
                    <span x-show="item.error" class="w-full text-red-700" x-text="item.error"></span>
                </li>
            </template>
        </ul>
    </section>

    @foreach ($zips as $zip)
        <section class="card" wire:key="zip-{{ $zip->id }}">
            <div class="flex flex-wrap items-center gap-3">
                <x-icon name="folder" class="size-5 text-brand" />
                <h2 class="min-w-0 flex-1 truncate">{{ $zip->original_name }}</h2>
                <span class="hint">{{ $size($zip->size) }}, {{ number_format(collect($zip->folders)->sum('count')) }} CVs found</span>
                <button type="button" class="btn btn-sm" wire:click="remove('{{ $zip->id }}')">Remove</button>
            </div>
            <table class="table stack mt-3 w-full">
                <thead><tr><th scope="col">Folder in ZIP</th><th scope="col">CVs</th><th scope="col">Category</th></tr></thead>
                <tbody>
                    @foreach ($zip->folders as $i => $row)
                        <tr wire:key="zip-{{ $zip->id }}-{{ $i }}">
                            <td class="font-medium sm:font-normal">{{ $row['folder'] === '' ? 'Not in a folder' : $row['folder'] }}</td>
                            <td data-label="CVs">{{ number_format($row['count']) }}</td>
                            <td>
                                <select class="field max-w-xs" aria-label="Category for {{ $row['folder'] ?: 'files not in a folder' }}" wire:change="setFolderCategory('{{ $zip->id }}', {{ $i }}, $event.target.value)">
                                    <option value="">{{ $row['folder'] === '' ? 'Uncategorised' : "New category: {$row['folder']}" }}</option>
                                    @foreach ($categories as $category)<option value="{{ $category->id }}" @selected($row['category_id'] === $category->id)>{{ $category->name }}</option>@endforeach
                                </select>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="hint mt-2">A folder name is only a label. Searches look at what each CV really says.</p>
        </section>
    @endforeach

    @if ($files->isNotEmpty())
        <section class="card">
            <div class="flex flex-wrap items-end gap-3">
                <h2 class="flex-1">{{ $files->count() }} separate {{ Str::plural('file', $files->count()) }}</h2>
                <div>
                    <label class="field-label" for="all">Category for all (optional)</label>
                    <select id="all" class="field" wire:model.live="categoryForAll">
                        <option value="">No category</option>
                        @foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach
                    </select>
                </div>
            </div>
            <ul class="mt-3 max-h-96 divide-y divide-slate-100 overflow-y-auto">
                @foreach ($files as $file)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2 text-sm" wire:key="file-{{ $file->id }}-{{ $file->category_id }}">
                        <span class="min-w-0 flex-1 truncate max-sm:basis-full">{{ $file->original_name }}</span>
                        <span class="text-slate-600">{{ $size($file->size) }}</span>
                        <span class="chip chip-yes">Uploaded</span>
                        <select class="field sm:w-48! max-sm:flex-1" aria-label="Category for {{ $file->original_name }}" wire:change="setCategory('{{ $file->id }}', $event.target.value)">
                            <option value="">No category</option>
                            @foreach ($categories as $category)<option value="{{ $category->id }}" @selected($file->category_id === $category->id)>{{ $category->name }}</option>@endforeach
                        </select>
                        <button type="button" class="btn btn-sm" wire:click="remove('{{ $file->id }}')">Remove</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($zips->isNotEmpty() || $files->isNotEmpty())
        <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="btn btn-primary px-6! py-3! text-base!" wire:click="start" :disabled="busy"><x-icon name="check" class="size-5" />Start import</button>
            <span class="hint" x-show="busy">Waiting for uploads to finish.</span>
            <span class="hint" x-show="!busy">You can still add more files first.</span>
        </div>
    @endif

    @if ($recent->isNotEmpty())
        <section class="card">
            <h2 class="mb-2">Recent imports</h2>
            @include('livewire.partials.imports', ['imports' => $recent])
        </section>
    @endif
</div>
