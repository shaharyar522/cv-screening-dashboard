@props(['status'])
<span {{ $attributes->class(['chip', 'chip-yes' => $status === 'ready', 'chip-ask' => $status === 'needs_review', 'bg-red-100 text-red-900' => $status === 'failed', 'chip-brand' => ! in_array($status, \App\Models\CvFile::FINISHED, true)]) }}>{{ \App\Models\CvFile::STATUS_LABELS[$status] ?? $status }}</span>
