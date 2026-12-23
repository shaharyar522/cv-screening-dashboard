@props(['type' => 'info'])
<span {{ $attributes->class(['tone', 'tone-'.(in_array($type, ['success', 'info', 'warning', 'error'], true) ? $type : 'info')]) }}><x-icon :name="['success' => 'check', 'warning' => 'alert', 'error' => 'x'][$type] ?? 'info'" class="size-[55%]" /></span>
