@extends('layouts.app')
@section('title', 'Supplier invoices')
@section('content')
<div class="page-head"><div><h1>Supplier invoices</h1><p>Recorded against purchase orders and matched to goods received. Record invoices from a PO page.</p></div></div>
<x-stats :cards="[
    ['Invoices', $stats['total'], 'fa-file-invoice-dollar', 'navy', route('invoices.index')],
    ['Unpaid', $stats['unpaid'], 'fa-hourglass-half', 'gold', route('invoices.index', ['payment_status' => 'open'])],
    ['Overdue', $stats['overdue'], 'fa-triangle-exclamation', $stats['overdue'] ? 'bad' : '', route('invoices.index', ['payment_status' => 'overdue'])],
    ['Outstanding ('.currency().')', ugx($stats['balance']), 'fa-scale-unbalanced', '', route('invoices.index', ['payment_status' => 'open'])],
]" />
<x-list-filters :list="$list">
    <div><label for="f_match">Match</label><select id="f_match" name="match_status"><option value="">All</option>@foreach(\App\Models\PurchaseInvoice::MATCH as $k => $v)<option value="{{ $k }}" @selected(request('match_status') === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label for="f_payment">Payment</label><select id="f_payment" name="payment_status"><option value="">All</option><option value="open" @selected(request('payment_status') === 'open')>Not fully paid</option><option value="overdue" @selected(request('payment_status') === 'overdue')>Overdue</option>@foreach(\App\Models\PurchaseInvoice::PAYMENT as $k => $v)<option value="{{ $k }}" @selected(request('payment_status') === $k)>{{ $v }}</option>@endforeach</select></div>
</x-list-filters>
@php($bulk = auth()->user()->can('delete-records'))
<div data-bulk-scope="invoices">
@if($bulk)<x-bulk-bar :action="route('invoices.bulk')" scope="invoices"><button class="btn small danger" name="action" value="delete" data-confirm="Delete the selected supplier invoices? Invoices with payments, photos, or already sent to the accounting package are skipped and listed. The purchase order goes back to not invoiced for those lines." data-confirm-ok="Yes, delete"><i class="fas fa-trash-can"></i> Delete</button></x-bulk-bar>@endif
<div class="card table-wrap"><table>
    <thead><tr>@if($bulk)<th class="check-col"><input type="checkbox" data-check-all aria-label="Select all on this page"></th>@endif<th>Ref</th><th>Supplier invoice</th><th>Supplier</th><th>PO</th><th>Date</th><th>Due</th><th class="num">Total</th><th class="num">Balance</th><th>Match</th><th>Payment</th></tr></thead>
    <tbody>@forelse($invoices as $i)
        <tr>@if($bulk)<td class="check-col"><input type="checkbox" value="{{ $i->id }}" data-row-check aria-label="Select {{ $i->pi_no }}"></td>@endif<td><a href="{{ route('invoices.show', $i) }}">{{ $i->pi_no }}</a></td><td>{{ $i->supplier_invoice_no }}</td><td>{{ $i->supplier->name }}</td><td>{{ $i->order->po_no }}</td>
            <td class="nowrap">{{ $i->invoice_date->format('d M Y') }}</td><td class="nowrap">{{ $i->due_date?->format('d M Y') }}</td><td class="num">{{ ugx($i->total) }}</td><td class="num">{{ ugx($i->balance()) }}</td>
            <td><span class="badge {{ $i->matchTone() }}">{{ \App\Models\PurchaseInvoice::MATCH[$i->match_status] }}</span></td><td><span class="badge {{ $i->paymentTone() }}">{{ \App\Models\PurchaseInvoice::PAYMENT[$i->payment_status] }}</span></td></tr>
    @empty <tr><td colspan="{{ $bulk ? 11 : 10 }}" class="empty">No supplier invoices{{ $list->isFiltered() ? ' match these filters' : '' }}.</td></tr> @endforelse</tbody>
</table></div>
</div>
<div class="pagination">{{ $invoices->links() }}</div>
@endsection
