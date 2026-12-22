<ul class="divide-y divide-slate-100 text-sm">
    @foreach ($imports as $import)
        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5">
            @can('upload cvs')<a class="link flex-1" href="{{ route('import', $import) }}">{{ $import->name }}</a>@else<span class="flex-1">{{ $import->name }}</span>@endcan
            <span>{{ $import->processed }} of {{ $import->total }} read</span>
            @if ($import->failed)<span class="text-red-700">{{ $import->failed }} failed</span>@endif
            @if ($import->duplicates)<span class="text-slate-600">{{ $import->duplicates }} duplicate</span>@endif
            <span class="text-slate-600">{{ $import->user?->name }}</span>
        </li>
    @endforeach
</ul>
