@extends('layouts.app')
@section('title', $equipment->exists ? 'Edit '.$equipment->asset_no : 'Register equipment')
@section('content')
<div class="page-head"><h1>{{ $equipment->exists ? 'Edit '.$equipment->asset_no : 'Register equipment' }}</h1></div>
<form method="POST" action="{{ $equipment->exists ? route('equipment.update', $equipment) : route('equipment.store') }}" class="card" style="max-width:760px">
    @csrf @if($equipment->exists) @method('PUT') @endif
    <div class="form-grid">
        <div class="field"><label for="eq_asset">Asset number</label><input id="eq_asset" type="text" name="asset_no" value="{{ old('asset_no', $equipment->asset_no) }}" required maxlength="40" placeholder="e.g. EQ-0012"></div>
        <div class="field"><label for="eq_name">Name</label><input id="eq_name" type="text" name="name" value="{{ old('name', $equipment->name) }}" required placeholder="e.g. Concrete mixer 350L"></div>
        <div class="field"><label for="eq_cat">Category</label><input id="eq_cat" type="text" name="category" value="{{ old('category', $equipment->category) }}" maxlength="100" list="eq-categories" placeholder="e.g. Power tools">
            <datalist id="eq-categories">@foreach($categories as $c)<option value="{{ $c }}">@endforeach</datalist></div>
        <div class="field"><label for="eq_serial">Serial number</label><input id="eq_serial" type="text" name="serial_no" value="{{ old('serial_no', $equipment->serial_no) }}" maxlength="100"></div>
        <div class="field"><label for="eq_barcode">Barcode on it <span class="muted">(optional)</span></label><input id="eq_barcode" type="text" name="barcode" value="{{ old('barcode', $equipment->barcode) }}" maxlength="64" autocomplete="off" placeholder="Leave empty to use the asset number"></div>
        <div class="field"><label for="eq_store">Home store</label><select id="eq_store" name="home_store_id" required>@foreach($stores as $s)<option value="{{ $s->id }}" @selected(old('home_store_id', $equipment->home_store_id) == $s->id)>{{ $s->label() }}</option>@endforeach</select></div>
        <div class="field"><label for="eq_bought">Bought on</label><input id="eq_bought" type="date" name="purchased_on" value="{{ old('purchased_on', $equipment->purchased_on?->format('Y-m-d')) }}" max="{{ now()->format('Y-m-d') }}"></div>
        <div class="field"><label for="eq_cost">Purchase cost ({{ currency() }})</label><input id="eq_cost" type="number" step="0.01" min="0" name="purchase_cost" value="{{ old('purchase_cost', $equipment->purchase_cost) }}"></div>
        <div class="field"><label for="eq_cond">Condition</label><select id="eq_cond" name="condition" required>@foreach(\App\Models\Equipment::CONDITIONS as $k => $v)<option value="{{ $k }}" @selected(old('condition', $equipment->condition) === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="field" style="grid-column:1/-1"><label for="eq_notes">Notes</label><input id="eq_notes" type="text" name="notes" value="{{ old('notes', $equipment->notes) }}" maxlength="1000"></div>
    </div>
    <button class="btn">Save</button>
</form>
@endsection
