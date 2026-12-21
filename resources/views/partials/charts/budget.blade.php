{{-- Budget used per project: actual + committed as a share of each project's own budget (DashboardCharts::budget).
     Expects $chart. Values in the tooltip are also in the Budget vs cost table below, so nothing depends on hovering. --}}
@php($fmt = fn ($v) => ugx($v).' '.currency())
<figure class="viz viz-budget" aria-labelledby="viz-budget-title">
    <figcaption>
        <h3 id="viz-budget-title">Budget used per project</h3>
        <p class="viz-sub">Actual and committed cost as a share of each project's own budget, highest first.</p>
        <ul class="viz-legend">
            <li><span class="viz-key s1" aria-hidden="true"></span> Actual</li>
            <li><span class="viz-key s2" aria-hidden="true"></span> Committed</li>
            <li><span class="viz-key ref" aria-hidden="true"></span> Budget (100%)</li>
        </ul>
    </figcaption>
    <div class="viz-hbars" style="--ref: {{ round(100 / $chart['axis'] * 100, 2) }}%">
        @foreach($chart['rows'] as $r)
            @php($p = $r['project'])
            @php($pct = (int) round($r['exposure_pct']))
            <div class="viz-hrow">
                <a class="viz-hlabel" href="{{ route('projects.show', $p) }}" title="{{ $p->name }}"><strong>{{ $p->code }}</strong> {{ $p->name }}</a>
                <div class="viz-track" tabindex="0" role="img"
                     aria-label="{{ $p->code }}: {{ $pct }}% of budget. Actual {{ $fmt($r['total']) }}, committed {{ $fmt($r['committed']) }}, budget {{ $fmt($r['budget']) }}."
                     data-tip-title="{{ $p->code }} {{ $p->name }}"
                     data-tip="{{ json_encode([['s1', 'Actual', $fmt($r['total'])], ['s2', 'Committed', $fmt($r['committed'])], ['ref', 'Budget', $fmt($r['budget'])], ['', 'Actual + committed', $pct.'% of budget']]) }}">
                    @if($r['actual_w'] > 0)<span class="viz-seg s1 @if($r['committed_w'] <= 0) viz-end-cap @endif" style="width: {{ $r['actual_w'] }}%"></span>@endif
                    @if($r['committed_w'] > 0)<span class="viz-seg s2 viz-end-cap" style="width: {{ $r['committed_w'] }}%"></span>@endif
                </div>
                <span class="viz-hvalue">{{ $pct }}%@if($r['clipped'])<i class="fas fa-caret-right" aria-hidden="true" title="Bar cut at {{ $chart['axis'] }}%"></i>@endif
                    @if($r['flag'] === 'over')<span class="badge rejected">Over budget</span>@elseif($r['flag'] === 'warn')<span class="badge pending">Near budget</span>@endif</span>
            </div>
        @endforeach
        <div class="viz-hrow viz-haxis" aria-hidden="true">
            <span></span>
            <div class="viz-ticks">@foreach($chart['ticks'] as $t)<span style="left: {{ round($t / $chart['axis'] * 100, 2) }}%">{{ $t }}%</span>@endforeach</div>
            <span></span>
        </div>
    </div>
    @if($chart['no_budget'])<p class="hint">{{ $chart['no_budget'] }} {{ \Illuminate\Support\Str::plural('project', $chart['no_budget']) }} with no budget set {{ $chart['no_budget'] === 1 ? 'is' : 'are' }} left out of the chart; {{ $chart['no_budget'] === 1 ? 'it is' : 'they are' }} still in the table.</p>@endif
</figure>
