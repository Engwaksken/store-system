{{-- Ranked bars for a report (App\Reports\RankedChart). Expects $chart. One series; a flag is a labelled badge,
     never colour alone. Every figure is also in the table below, so nothing depends on hovering. --}}
<figure class="viz viz-ranked" aria-labelledby="viz-{{ $chart['key'] }}-title">
    <figcaption>
        <h3 id="viz-{{ $chart['key'] }}-title">{{ $chart['title'] }}</h3>
        <p class="viz-sub">{{ $chart['subtitle'] }}</p>
        @if($chart['ref'] !== null && $chart['refLabel'])<ul class="viz-legend"><li><span class="viz-key ref" aria-hidden="true"></span> {{ $chart['refLabel'] }}</li></ul>@endif
    </figcaption>
    <div @class(['viz-hbars', 'viz-noref' => $chart['ref'] === null]) @if($chart['ref'] !== null) style="--ref: {{ $chart['ref'] }}%" @endif>
        @foreach($chart['rows'] as $r)
            <div class="viz-hrow">
                @if($r['url'])<a class="viz-hlabel" href="{{ $r['url'] }}" title="{{ $r['label'] }} {{ $r['sub'] }}"><strong>{{ $r['label'] }}</strong> {{ $r['sub'] }}</a>
                @else<span class="viz-hlabel" title="{{ $r['label'] }} {{ $r['sub'] }}"><strong>{{ $r['label'] }}</strong> {{ $r['sub'] }}</span>@endif
                <div class="viz-track" tabindex="0" role="img"
                     aria-label="{{ $r['label'] }} {{ $r['sub'] }}: {{ $r['display'] }}{{ $r['flag'] && $chart['flagText'][$r['flag']] ? ', '.$chart['flagText'][$r['flag']] : '' }}."
                     data-tip-title="{{ trim($r['label'].' '.$r['sub']) }}"
                     data-tip="{{ json_encode(array_merge([['s1', $chart['title'], $r['display']]], array_map(fn ($t) => ['', $t[0], $t[1]], $r['tip']))) }}">
                    @if($r['width'] > 0)<span class="viz-seg s1 viz-end-cap" style="width: {{ $r['width'] }}%"></span>@endif
                </div>
                <span class="viz-hvalue">{{ $r['display'] }}@if($r['clipped'])<i class="fas fa-caret-right" aria-hidden="true" title="Bar cut at the end of the scale"></i>@endif
                    @if($r['flag'] === 'bad' && $chart['flagText']['bad'])<span class="badge rejected">{{ $chart['flagText']['bad'] }}</span>@elseif($r['flag'] === 'warn' && $chart['flagText']['warn'])<span class="badge pending">{{ $chart['flagText']['warn'] }}</span>@endif</span>
            </div>
        @endforeach
        <div class="viz-hrow viz-haxis" aria-hidden="true">
            <span></span>
            <div class="viz-ticks">@foreach($chart['ticks'] as $t)<span style="left: {{ $t['at'] }}%">{{ $t['label'] }}</span>@endforeach</div>
            <span></span>
        </div>
    </div>
    @if($chart['more'])<p class="hint">{{ $chart['more'] }}</p>@endif
</figure>
