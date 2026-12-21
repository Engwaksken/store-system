{{-- Project spending per month, stacked: materials issued (net of returns) + cash expenses (DashboardCharts::monthly).
     Expects $chart. The "Show figures" table carries every value, so nothing depends on hovering. --}}
@php($fmt = fn ($v) => ugx($v).' '.currency())
@php($C = \App\Services\DashboardCharts::class)
<figure class="viz viz-monthly" aria-labelledby="viz-monthly-title">
    <figcaption>
        <h3 id="viz-monthly-title">Project spending per month</h3>
        <p class="viz-sub">Last 12 months: {{ $fmt($chart['total']) }} in all. Materials are valued at issue cost, less returns.</p>
        <ul class="viz-legend">
            <li><span class="viz-key s1" aria-hidden="true"></span> Materials issued</li>
            <li><span class="viz-key s2" aria-hidden="true"></span> Expenses</li>
        </ul>
    </figcaption>
    <div class="viz-cols">
        <div class="viz-yaxis" aria-hidden="true">
            @foreach($chart['ticks'] as $t)<span style="bottom: {{ $chart['max'] > 0 ? round($t / $chart['max'] * 100, 2) : 0 }}%">{{ $C::compact($t) }}</span>@endforeach
        </div>
        <div class="viz-plot">
            @foreach($chart['ticks'] as $t)<i class="viz-grid" style="bottom: {{ $chart['max'] > 0 ? round($t / $chart['max'] * 100, 2) : 0 }}%" aria-hidden="true"></i>@endforeach
            @foreach($chart['months'] as $m)
                <div class="viz-col @if($m['current']) current @endif" tabindex="0" role="img"
                     aria-label="{{ $m['long'] }}: materials {{ $fmt($m['materials']) }}, expenses {{ $fmt($m['expenses']) }}, total {{ $fmt($m['total']) }}."
                     data-tip-title="{{ $m['long'] }}{{ $m['current'] ? ' (so far)' : '' }}"
                     data-tip="{{ json_encode([['s1', 'Materials', $fmt($m['materials'])], ['s2', 'Expenses', $fmt($m['expenses'])], ['', 'Total', $fmt($m['total'])]]) }}">
                    <div class="viz-stack">
                        @if($m['materials_h'] > 0)<span class="viz-seg s1 @if($m['expenses_h'] <= 0) viz-end-cap @endif" style="height: {{ $m['materials_h'] }}%"></span>@endif
                        @if($m['expenses_h'] > 0)<span class="viz-seg s2 viz-end-cap" style="height: {{ $m['expenses_h'] }}%"></span>@endif
                        @if($m['current'] && (float) $m['total'] > 0)<b class="viz-cap">{{ $C::compact($m['total']) }}</b>@endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="viz-xaxis" aria-hidden="true">
            @foreach($chart['months'] as $m)<span>{{ $m['label'] }}@if($m['year'])<small>{{ $m['year'] }}</small>@endif</span>@endforeach
        </div>
    </div>
    <details class="viz-figures">
        <summary>Show figures</summary>
        <div class="table-wrap"><table>
            <thead><tr><th>Month</th><th class="num">Materials ({{ currency() }})</th><th class="num">Expenses ({{ currency() }})</th><th class="num">Total ({{ currency() }})</th></tr></thead>
            <tbody>@foreach(array_reverse($chart['months']) as $m)<tr><td>{{ $m['long'] }}</td><td class="num">{{ ugx($m['materials']) }}</td><td class="num">{{ ugx($m['expenses']) }}</td><td class="num">{{ ugx($m['total']) }}</td></tr>@endforeach</tbody>
            <tfoot><tr><td>Total</td><td class="num">{{ ugx(collect($chart['months'])->reduce(fn ($s, $m) => bcadd($s, $m['materials'], 2), '0')) }}</td><td class="num">{{ ugx(collect($chart['months'])->reduce(fn ($s, $m) => bcadd($s, $m['expenses'], 2), '0')) }}</td><td class="num">{{ ugx($chart['total']) }}</td></tr></tfoot>
        </table></div>
    </details>
</figure>
