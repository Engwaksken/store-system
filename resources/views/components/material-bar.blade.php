@props(['available', 'used' => 0, 'left' => null, 'live' => false])
{{-- What was on site, as one bar: used, left, and (hatched) what a count could not find. Drawing only: the exact figures
     stand beside it. `live` lets app.js redraw it while quantities are typed. --}}
@php
    $available = max(0, (float) $available);
    $used = max(0, (float) $used);
    $left = max(0, $left === null ? $available - $used : (float) $left);
    $gap = max(0, $available - $used - $left);
    $all = $used + $left + $gap;
@endphp
<div class="mat-bar" aria-hidden="true" @if($live) data-material-bar="{{ $available }}" @endif>
    @foreach(['mat-used' => $used, 'mat-left' => $left, 'mat-gap' => $gap] as $part => $amount)<span class="{{ $part }}" style="width:{{ $all > 0 ? round($amount / $all * 100, 2) : 0 }}%" @if($amount <= 0) hidden @endif></span>@endforeach
</div>
