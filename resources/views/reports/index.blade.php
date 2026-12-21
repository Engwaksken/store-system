@extends('layouts.app')
@section('title', 'Reports')
@section('content')
<div class="page-head"><div><h1>Reports</h1><p>Every report can be printed or exported to Excel, PDF or CSV. Rows are limited to what you are allowed to see.</p></div></div>

{{-- One tab per group; the last one opened is remembered, and /reports#finance opens that group. --}}
<x-tabs id="reports">
@foreach($groups as $key => $group)
    <x-tab :name="$key" :title="$group['name']" :icon="$group['icon']" :count="count($group['reports'])">
        <p class="report-group-intro">{{ $group['description'] }}</p>
        <div class="report-grid">
            @foreach($group['reports'] as $r)
                <a class="report-card" href="{{ route($r['route']) }}">
                    <span class="report-card-icon"><i class="fas {{ $r['icon'] }}" aria-hidden="true"></i></span>
                    <span class="report-card-body">
                        <strong>{{ $r['name'] }}</strong>
                        <span>{{ $r['description'] }}</span>
                    </span>
                    <i class="fas fa-arrow-right report-card-go" aria-hidden="true"></i>
                </a>
            @endforeach
        </div>
    </x-tab>
@endforeach
</x-tabs>
@endsection
