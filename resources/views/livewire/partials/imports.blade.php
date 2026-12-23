<ul class="divide-y divide-slate-100 text-sm">
    @foreach ($imports as $import)
        <li class="py-3">
            @can('upload cvs')<a class="name" href="{{ route('import', $import) }}">{{ $import->name }}</a>@else<span class="font-semibold text-slate-900">{{ $import->name }}</span>@endcan
            <p class="mt-0.5 flex flex-wrap gap-x-4 gap-y-0.5 text-slate-600">
            <span>{{ $import->processed }} of {{ $import->total }} read</span>
            @if ($import->failed)<span class="text-red-700">{{ $import->failed }} failed</span>@endif
            @if ($import->duplicates)<span class="text-slate-600">{{ $import->duplicates }} duplicate</span>@endif
            <span>{{ $import->user?->name }}</span>
            </p>
        </li>
    @endforeach
</ul>
