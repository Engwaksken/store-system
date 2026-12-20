@extends('layouts.app')
@section('title', 'Item labels')
@section('content')
<div class="page-head no-print"><div><x-back-link :href="route('items.index')">Stock &amp; items</x-back-link><h1>Item labels</h1>
    <p>Stick these on shelves, bins and bags. Phone cameras read the QR code; ordinary handheld scanners read the barcode. Both carry the product barcode, or the SKU when the item has none.</p></div>
    <button type="button" class="btn" data-print><i class="fas fa-print"></i> Print labels</button></div>
<form method="GET" action="{{ route('items.labels') }}" class="card no-print form-grid" style="align-items:end">
    @foreach(request('ids', []) as $id)<input type="hidden" name="ids[]" value="{{ (int) $id }}">@endforeach
    <div class="field"><label for="l_category">Category</label><select id="l_category" name="category_id"><option value="">{{ request('ids') ? 'The chosen items' : 'All active items' }}</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div class="field"><label for="l_copies">Copies of each</label><input id="l_copies" type="number" name="copies" min="1" max="50" value="{{ $copies }}"></div>
    <div class="field"><button class="btn secondary">Show</button></div>
</form>
@if($items->isEmpty())
    <p class="empty">No active items to label.</p>
@else
<div class="label-sheet">
    @foreach($items as $item)
        @php($code = $item->labelCode())
        @php($qr = \App\Support\Qr::svg($code, 96))
        @php($bar = preg_match('/^[\x20-\x7E]+$/', $code) ? \App\Support\Code128::svg($code, 34, 1.2) : null)
        @for($c = 0; $c < $copies; $c++)
            <div class="item-label">
                <div class="item-label-qr">{!! $qr !!}</div>
                <div class="item-label-text">
                    <strong>{{ \Illuminate\Support\Str::limit($item->name, 48) }}</strong>
                    <span>{{ $item->sku }} · {{ $item->unit->abbreviation }}</span>
                    @if($bar)<div class="item-label-bar">{!! $bar !!}</div>@endif
                    <code>{{ $code }}</code>
                </div>
            </div>
        @endfor
    @endforeach
</div>
@endif
@endsection
