@props(['steps', 'label' => 'Progress', 'compact' => false])
{{-- Status progress line. Each step: ['label', 'state' (done, current, back, next), 'by', 'at' (date or null)].
     "back" is a step that was sent back for correction. compact: stays across on phones, without names and dates. --}}
<ol @class(['steps', 'compact' => $compact]) aria-label="{{ $label }}">
    @foreach($steps as $i => $s)
        <li @class(['step', $s['state']]) @if(in_array($s['state'], ['current', 'back'], true)) aria-current="step" @endif>
            <span class="step-dot" aria-hidden="true">@if($s['state'] === 'next'){{ $i + 1 }}@else<i class="fas {{ $s['state'] === 'back' ? 'fa-rotate-left' : ($s['state'] === 'current' && $s['label'] === 'Draft' ? 'fa-pen' : 'fa-check') }}"></i>@endif</span>
            <strong>{{ $s['label'] }}@if($s['state'] === 'next')<span class="sr-only"> (not yet)</span>@endif</strong>
            @if($s['by'] || $s['at'])<small>{{ implode(', ', array_filter([$s['by'], local_time($s['at'], 'j M H:i')])) }}</small>@endif
        </li>
    @endforeach
</ol>
