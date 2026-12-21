@props(['cards' => []])
{{-- Row of statistics cards. Each card: [label, value, icon, tone ('', navy, gold, bad), optional url].
     The url makes the card a link:
      - a link to this same list with filters (route('claims.index', ['status' => 'paid'])) filters the list. While those
        filters are on, the card shows as selected and links back to the list without them (other filters stay);
      - a link to this same list with no filters is the "all" card: selected when nothing is filtered, and clears every filter;
      - '#name' opens that tab (or jumps to that section) on this page; any other url is a plain link. --}}
@php
    $cards = array_values(array_filter($cards));
    $req = request();
    $norm = fn (?string $p) => '/'.trim((string) $p, '/');
    $herePath = $norm($req->getPathInfo());
    // Filters now on, without paging / export keys and empty values.
    $current = collect($req->query())->except(['page', 'format'])->reject(fn ($v) => $v === null || $v === '')->all();
    $link = function (?string $url) use ($norm, $herePath, $current, $req): array {
        if (! $url) {
            return [null, null];
        }
        if (str_starts_with($url, '#')) {
            return [$url, 'tab'];
        }
        if ($norm(parse_url($url, PHP_URL_PATH)) !== $herePath) {
            return [$url, null];
        }
        parse_str((string) parse_url($url, PHP_URL_QUERY), $want);
        if (! $want) {
            return [$url, $current ? 'all' : 'all-on'];
        }
        foreach ($want as $k => $v) {
            if (! array_key_exists($k, $current) || (string) (is_array($current[$k]) ? '' : $current[$k]) !== (string) (is_array($v) ? '' : $v)) {
                return [$url, 'filter'];
            }
        }
        $rest = \Illuminate\Support\Arr::except($current, array_keys($want));

        return [$req->url().($rest ? '?'.http_build_query($rest) : ''), 'filter-on'];
    };
@endphp
@if(count($cards))
<div @class(['grid', 'stats-row', 'grid-'.min(4, max(2, count($cards)))]) style="--n:{{ min(5, count($cards)) }}">
    @foreach($cards as $c)
        @php([$label, $value, $icon, $tone, $url] = array_pad($c, 5, null))
        @php([$href, $kind] = $link($url))
        @php($on = in_array($kind, ['filter-on', 'all-on'], true))
        @php($quiet = (string) $value === '0')
        @php($hint = match ($kind) {
            'filter' => 'Show only: '.$label,
            'filter-on' => 'Showing only: '.$label.'. Select to show all.',
            'all' => 'Clear the filters and show everything',
            'tab' => 'Open: '.$label,
            default => null,
        })
        @if($href)<a href="{{ $href }}" @class(['stat', $tone, 'is-zero' => $quiet, 'active' => $on]) @if($on) aria-current="true" @endif @if($hint) title="{{ $hint }}" @endif @if($kind === 'tab') data-open-tab @endif>@else<div @class(['stat', $tone, 'is-zero' => $quiet])>@endif
            <span class="stat-icon"><i class="fas {{ $icon }}" aria-hidden="true"></i></span>
            <div class="stat-body"><div class="label">{{ $label }}</div><div class="value">{{ $value }}</div>
                @if($kind === 'filter-on')<span class="sr-only">(filter on; select to remove it)</span>@endif</div>
            @php($go = match ($kind) { 'filter' => 'fa-filter', 'filter-on' => 'fa-xmark', 'all' => 'fa-filter-circle-xmark', 'all-on' => null, 'tab' => 'fa-arrow-down', default => 'fa-arrow-right' })
            @if($href && $go)<i class="fas stat-go {{ $go }}" aria-hidden="true"></i>@endif
        @if($href)</a>@else</div>@endif
    @endforeach
</div>
@endif
