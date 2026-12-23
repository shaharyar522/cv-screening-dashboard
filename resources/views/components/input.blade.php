@props(['label', 'name', 'type' => 'text'])
<div>
    <label class="field-label" for="{{ $name }}">{{ $label }}</label>
    <div class="relative">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" {{ $attributes->class(['field min-h-11', 'pr-16!' => $type === 'password']) }} @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
        @if ($type === 'password')<button type="button" class="absolute inset-y-1 right-1 rounded-lg px-3 text-[0.8125rem] font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900" data-reveal="{{ $name }}" aria-label="Show or hide {{ strtolower($label) }}">Show</button>@endif
    </div>
    @error($name)<p class="error flex items-start gap-1.5" id="{{ $name }}-error"><x-icon name="alert" class="mt-0.5 size-4" />{{ $message }}</p>@enderror
</div>
