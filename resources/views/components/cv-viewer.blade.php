@props(['cv'])
{{-- People who may download see the original. Others see page images, so the file itself is never sent to them. --}}
@if (! $cv)
    <p class="hint p-6">There is no CV file for this person.</p>
@elseif ($cv->isPdf() && auth()->user()->can('download', $cv))
    <iframe src="{{ route('cv.file', $cv) }}#navpanes=0&view=FitH" title="CV preview" {{ $attributes->merge(['class' => 'h-[75vh] lg:h-[calc(100dvh-8rem)] w-full rounded-lg border border-slate-200 bg-slate-50']) }}></iframe>
@else
    @php($pages = count(app(\App\Services\CvPreview::class)->pages($cv)))
    <div {{ $attributes->merge(['class' => 'h-[75vh] lg:h-[calc(100dvh-8rem)] w-full space-y-3 overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-3']) }} tabindex="0" role="region" aria-label="CV preview">
        @for ($i = 1; $i <= $pages; $i++)
            <img src="{{ route('cv.page', [$cv, $i]) }}" alt="CV page {{ $i }}" class="mx-auto w-full max-w-3xl border border-slate-200 bg-white" loading="lazy">
        @endfor
        @if ($pages === 0)
            <p class="hint">{{ $cv->extracted_text ? 'This file type is shown as text.' : 'This file cannot be shown here.' }}</p>
            <div class="whitespace-pre-wrap text-sm" dir="auto">{{ $cv->extracted_text }}</div>
        @endif
    </div>
@endif
