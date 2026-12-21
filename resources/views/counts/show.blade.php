@extends('layouts.app')
@section('title', $count->count_no)
@section('content')
@php($editable = Gate::allows('edit-count', $count))
<div class="page-head"><div>@can('view-counts')<x-back-link :href="route('counts.index')">Stock counts</x-back-link>@endcan<h1>Stock count {{ $count->count_no }} <span class="badge {{ $count->tone() }}">{{ $count->statusLabel() }}</span></h1>
    <p>{{ $count->store->label() }} · opened {{ $count->created_at->format('d M Y H:i') }} by {{ $count->counter->name }}@if($count->notes) · {{ $count->notes }}@endif</p></div>
    <button type="button" class="btn secondary no-print" data-print><i class="fas fa-print"></i> Print count sheet</button></div>

<div class="no-print">
<x-stats :cards="[
    ['Lines', number_format($count->lines->count()), 'fa-list', 'navy', '#count-sheet'],
    ['Counted', number_format($count->lines->whereNotNull('counted_qty')->count()), 'fa-clipboard-check', '', '#count-sheet'],
    ['Variances', number_format($count->lines->filter(fn ($l) => $l->variance() !== null && (float) $l->variance() != 0)->count()), 'fa-scale-unbalanced', 'gold', '#count-sheet'],
    ['Adjustments posted', number_format($count->adjustments->count()), 'fa-sliders', '', '#adjustments'],
]" />
</div>

@if($count->decided_at)
    <div class="alert {{ $count->status === 'approved' ? 'ok' : 'bad' }}">{{ $count->statusLabel() }} by {{ $count->decider->name }} on {{ $count->decided_at->format('d M Y H:i') }}@if($count->decision_reason): {{ $count->decision_reason }}@endif
        @if($count->adjustments->isNotEmpty()) · {{ $count->adjustments->count() }} adjustment(s) posted ({{ $count->adjustments->pluck('adjustment_no')->implode(', ') }})@endif</div>
@endif

@can('decide-count', $count)
<form method="POST" action="{{ route('counts.decide', $count) }}" class="card no-print" style="max-width:640px">
    @csrf
    <h2>Approve or reject</h2>
    <p class="muted">Approving posts each variance as a stock adjustment (counted - book) on {{ $count->store->name }}.</p>
    <div class="field"><label for="reason">Comment (required to reject)</label><input id="reason" type="text" name="reason"></div>
    <div class="actions"><button class="btn" name="decision" value="approved"><i class="fas fa-check"></i> Approve &amp; post</button><button class="btn danger" name="decision" value="rejected" data-confirm="Reject this document? The person who raised it will be notified." data-confirm-ok="Yes, reject"><i class="fas fa-ban"></i> Reject</button></div>
</form>
@endcan

<x-tabs id="count-show">
    <x-tab title="Count sheet" icon="fa-clipboard-list" :count="$count->lines->count()" name="sheet">
        <form method="POST" action="{{ route('counts.update', $count) }}">
            @csrf @method('PUT')
            @if($editable)@include('partials.scan-bar', ['mode' => 'count', 'placeholder' => 'Scan an item to jump to its line'])@endif
            <div class="table-wrap"><table>
                <thead><tr><th>SKU</th><th data-cell="title">Item</th><th>Unit</th><th class="num">Book qty</th><th class="num">Counted</th><th class="num">Variance</th><th>Reason (required if variance)</th></tr></thead>
                <tbody>@foreach($count->lines->sortBy(fn ($l) => $l->item->name) as $l)
                    @php($v = $l->variance())
                    <tr @class(['low' => $v !== null && (float) $v != 0]) data-count-codes="{{ mb_strtolower(collect([$l->item->sku, $l->item->barcode])->filter()->implode('|')) }}" data-count-name="{{ $l->item->name }}"><td>{{ $l->item->sku }}</td><td>{{ $l->item->name }}</td><td>{{ $l->item->unit->abbreviation }}</td><td class="num">{{ qty($l->system_qty) }}</td>
                        @if($editable)
                            <td class="num"><input type="number" step="0.001" min="0" name="lines[{{ $l->id }}][counted_qty]" value="{{ old("lines.{$l->id}.counted_qty", $l->counted_qty === null ? '' : (float) $l->counted_qty) }}" aria-label="Counted {{ $l->item->sku }}"></td>
                            <td class="num">{{ $v === null ? '' : ($v > 0 ? '+' : '').qty($v) }}</td>
                            <td><input type="text" name="lines[{{ $l->id }}][reason]" value="{{ old("lines.{$l->id}.reason", $l->reason) }}" aria-label="Reason {{ $l->item->sku }}"></td>
                        @else
                            <td class="num">{{ $l->counted_qty === null ? '-' : qty($l->counted_qty) }}</td><td class="num">{{ $v === null ? '' : ($v > 0 ? '+' : '').qty($v) }}</td><td>{{ $l->reason }}</td>
                        @endif</tr>
                @endforeach</tbody>
            </table></div>
            @if($editable)
                <p class="hint">Save as often as you like. Submitting locks the sheet and sends it for approval.</p>
                <div class="actions"><button class="btn secondary" name="action" value="save">Save counts</button><button class="btn" name="action" value="submit">Submit for approval</button></div>
            @endif
        </form>
    </x-tab>
    <x-tab title="Adjustments" icon="fa-sliders" :count="$count->adjustments->count()" name="adjustments">
        @if($count->adjustments->isNotEmpty())
            <ul>@foreach($count->adjustments as $adj)<li>{{ $adj->adjustment_no }}</li>@endforeach</ul>
        @endif
    </x-tab>
</x-tabs>
<div class="signatures print-only"><div>Counted by</div><div>Witness</div><div>Approved by</div></div>
@endsection
