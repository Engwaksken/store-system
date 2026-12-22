@props(['steps', 'label' => 'Progress'])
{{-- Status progress line. Each step: ['label', 'state' (done, current, back, next), 'by', 'at' (date or null)].
     "back" is a step that was sent back for correction. --}}
<ol class="steps" aria-label="{{ $label }}">
    @foreach($steps as $i => $s)
        <li @class(['step', $s['state']]) @if(in_array($s['state'], ['current', 'back'], true)) aria-current="step" @endif>
            <span class="step-dot" aria-hidden="true">@if($s['state'] === 'next'){{ $i + 1 }}@else<i class="fas {{ $s['state'] === 'back' ? 'fa-rotate-left' : ($s['state'] === 'current' && $i === 0 ? 'fa-pen' : 'fa-check') }}"></i>@endif</span>
            <strong>{{ $s['label'] }}@if($s['state'] === 'next')<span class="sr-only"> (not yet)</span>@endif</strong>
            @if($s['by'] || $s['at'])<small>{{ implode(', ', array_filter([$s['by'], local_time($s['at'], 'j M H:i')])) }}</small>@endif
        </li>
    @endforeach
</ol>
