@extends('layouts.app')
@section('title', 'System health')
@section('content')
<div class="page-head"><div><h1>System health</h1><p>Whether the server, its scheduled jobs and backups are working, and any unexpected errors. For an uptime monitor, use <code>{{ route('health') }}</code> (answers 200 when healthy, 503 when not).</p></div></div>

<div class="card table-wrap"><table>
    <thead><tr><th>Check</th><th>Result</th><th>Detail</th></tr></thead>
    <tbody>@foreach($checks as $name => $c)
        <tr><td>{{ ucfirst($name) }}</td><td><span class="badge {{ $c['ok'] ? 'approved' : ($c['critical'] ? 'rejected' : 'pending') }}">{{ $c['ok'] ? 'OK' : ($c['critical'] ? 'Failing' : 'Check') }}</span></td><td>{{ $c['detail'] }}</td></tr>
    @endforeach</tbody>
</table></div>

<div class="page-head" style="margin-top:1.5rem"><h2>Unexpected errors</h2>
    @if($reports->isNotEmpty())<form method="POST" action="{{ route('system.errors.resolve-all') }}" class="inline-form">@csrf @method('DELETE')<button class="btn secondary small" data-confirm="Clear the whole error list?">Clear all</button></form>@endif</div>
<p class="hint">Each error is listed once with how often it happened. Administrators get an e-mail the first time, and at most once an hour after that (set <code>CMS_ERROR_ALERT_EMAIL</code> to send them elsewhere). Mark an error fixed once the cause is dealt with.</p>
<div data-bulk-scope="errors">
<x-bulk-bar :action="route('system.errors.bulk')" scope="errors"><button class="btn small" name="action" value="resolve" data-confirm="Mark the selected errors fixed? They are removed from the list and come back only if they happen again." data-confirm-ok="Yes, mark fixed"><i class="fas fa-check"></i> Mark fixed</button></x-bulk-bar>
<div class="table-wrap"><table>
    <thead><tr><th class="check-col"><input type="checkbox" data-check-all aria-label="Select all errors"></th><th>Last seen</th><th>Error</th><th>Where</th><th class="num">Times</th><th>Request</th><th></th></tr></thead>
    <tbody>@forelse($reports as $e)
        <tr><td class="check-col"><input type="checkbox" value="{{ $e->id }}" data-row-check aria-label="Select {{ class_basename($e->class) }} at {{ $e->file }}:{{ $e->line }}"></td><td class="nowrap">{{ $e->last_seen_at->diffForHumans() }}</td><td><strong>{{ class_basename($e->class) }}</strong><br><span class="muted" style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($e->message, 600) }}</span></td>
            <td><code>{{ $e->file }}:{{ $e->line }}</code></td><td class="num">{{ number_format($e->count) }}</td><td>{{ \Illuminate\Support\Str::limit($e->url, 80) }}@if($e->user)<br><span class="muted">{{ $e->user->name }}</span>@endif</td>
            <td class="right"><form method="POST" action="{{ route('system.errors.resolve', $e) }}" class="inline-form">@csrf @method('DELETE')<button class="btn small secondary">Mark fixed</button></form></td></tr>
    @empty <tr><td colspan="7" class="empty">No unexpected errors.</td></tr> @endforelse</tbody>
</table></div>
</div>
@endsection
