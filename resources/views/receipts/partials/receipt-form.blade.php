{{-- Stock receipt / opening balance entry form (used on its own, or as the first tab for opening balances). --}}
<form method="POST" action="{{ route('receipts.store') }}" enctype="multipart/form-data" @class(['card' => ! ($inTabs ?? false)])>
    @csrf <input type="hidden" name="type" value="{{ $type }}"> @include('partials.idem')
    <div class="form-grid">
        <div class="field"><label for="store_id">Store</label><select id="store_id" name="store_id" required>@foreach($stores as $s)<option value="{{ $s->id }}" @selected(old('store_id', request('store_id')) == $s->id)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="field"><label>Date received</label><input type="date" name="received_on" value="{{ old('received_on', now()->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}" required></div>
        @if($type === 'purchase')
            <div class="field"><label>Supplier</label><input type="text" name="supplier_name" value="{{ old('supplier_name') }}" required></div>
            <div class="field"><label>Reference (invoice / delivery note)</label><input type="text" name="reference" value="{{ old('reference') }}"></div>
        @endif
        <div class="field"><label>Notes</label><input type="text" name="notes" value="{{ old('notes') }}"></div>
        @if($type === 'purchase')
            @include('partials.photo-input', ['label' => 'Photo of the signed delivery note', 'required' => \App\Services\PhotoProof::deliveryPhotoRequired()])
        @endif
    </div>
    @include('partials.scan-bar', ['mode' => 'lines', 'target' => '#lines'])
    <div class="table-wrap"><table id="lines" class="line-table">
        <thead><tr><th>Item</th><th class="num">Quantity</th><th class="num">Unit cost ({{ currency() }}) <span class="muted" title="Per the unit chosen on the line">per unit</span></th></tr></thead>
        <tbody>@for($n = 0; $n < max(4, count(old('lines', []))); $n++)
            <tr><td><select name="lines[{{ $n }}][item_id]"><option value="">Select item</option>@foreach($items as $i)<option value="{{ $i->id }}" @if($i->conversions->isNotEmpty()) data-units="{{ $i->unitsJson() }}"@endif @selected(old("lines.$n.item_id") == $i->id)>{{ $i->sku }} - {{ $i->name }} ({{ $i->unit->abbreviation }})</option>@endforeach</select></td>
                <td class="num"><div class="qty-unit"><input type="number" step="0.001" min="0" name="lines[{{ $n }}][qty]" value="{{ old("lines.$n.qty") }}" aria-label="Quantity"><x-unit-select :line="$n" :selected="old('lines.'.$n.'.unit_id')" /></div></td>
                <td class="num"><input type="number" step="0.01" min="0" name="lines[{{ $n }}][unit_cost]" placeholder="0.00" value="{{ old("lines.$n.unit_cost") }}"></td></tr>
        @endfor</tbody>
    </table></div>
    <p><button type="button" class="btn secondary small" data-add-line="#lines"><i class="fas fa-plus"></i> Add line</button></p>
    <p class="hint">Leave unused rows empty. Each item may appear once.</p>
    <button class="btn"><i class="fas fa-check"></i> Post to stock</button>
</form>
