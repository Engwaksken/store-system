@extends('layouts.app')
@section('title', 'Equipment labels')
@section('content')
<div class="page-head no-print"><div><x-back-link :href="route('equipment.index')">Tools &amp; equipment</x-back-link><h1>Equipment labels</h1>
    <p>Fix a label to each tool. Scanning it opens the equipment page, where it is checked out or returned.</p></div>
    <button type="button" class="btn" data-print><i class="fas fa-print"></i> Print labels</button></div>
@if($rows->isEmpty())
    <p class="empty">No equipment to label.</p>
@else
<div class="label-sheet">
    @foreach($rows as $e)
        @php($code = $e->labelCode())
        <div class="item-label">
            <div class="item-label-qr">{!! \App\Support\Qr::svg($code, 96) !!}</div>
            <div class="item-label-text">
                <strong>{{ \Illuminate\Support\Str::limit($e->name, 48) }}</strong>
                <span>{{ $companyName ?? config('app.name') }}</span>
                @if(preg_match('/^[\x20-\x7E]+$/', $code))<div class="item-label-bar">{!! \App\Support\Code128::svg($code, 34, 1.2) !!}</div>@endif
                <code>{{ $code }}</code>
            </div>
        </div>
    @endforeach
</div>
@endif
@endsection
