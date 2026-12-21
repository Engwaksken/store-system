@extends('layouts.app')
@section('title', $equipment->asset_no)
@section('content')
@php($e = $equipment)
@php($conditions = \App\Models\Equipment::CONDITIONS)
<div class="page-head"><div><x-back-link :href="route('equipment.index')">Tools &amp; equipment</x-back-link>
    <h1>{{ $e->name }} <span class="badge {{ $e->tone() }}">{{ $e->statusLabel() }}@if($e->isOverdue()) · overdue @endif</span></h1>
    <p>{{ $e->asset_no }}@if($e->serial_no) · serial {{ $e->serial_no }}@endif @if($e->category) · {{ $e->category }}@endif · home store {{ $e->homeStore->label() }}</p></div>
    @if($canOperate)<div class="actions"><a class="btn secondary" href="{{ route('equipment.labels', ['ids' => [$e->id]]) }}"><i class="fas fa-barcode"></i> Print label</a><a class="btn secondary" data-modal href="{{ route('equipment.edit', $e) }}"><i class="fas fa-pen"></i> Edit</a></div>@endif</div>

<x-stats :cards="[
    ['Condition', $conditions[$e->condition] ?? $e->condition, 'fa-heart-pulse', $e->condition === 'damaged' || $e->condition === 'poor' ? 'bad' : '', '#history'],
    ['Project', $e->project?->code ?? '-', 'fa-diagram-project', 'navy', $e->project && Gate::allows('view-project', $e->project) ? route('projects.show', $e->project) : null],
    ['Holder', $e->holderLabel() ?? '-', 'fa-user', '', '#history'],
    ['Due back', $e->due_on?->format('d M Y') ?? '-', 'fa-calendar', $e->isOverdue() ? 'bad' : 'gold', '#details'],
]" />

@if($canOperate && $e->status !== 'retired')
<div class="card no-print">
    @switch($e->status)
        @case('available')
            <h2>Check out to a project</h2>
            <form method="POST" action="{{ route('equipment.act', [$e, 'check-out']) }}" class="form-grid" style="align-items:end">
                @csrf
                <div class="field"><label for="co_project">Project</label><select id="co_project" name="project_id" required><option value="">Choose</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected(old('project_id') == $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach</select></div>
                <div class="field"><label for="co_holder">Taken by (user)</label><select id="co_holder" name="holder_id"><option value="">Someone without an account</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(old('holder_id') == $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                <div class="field"><label for="co_name">...or their name</label><input id="co_name" type="text" name="holder_name" value="{{ old('holder_name') }}" maxlength="255" placeholder="e.g. subcontractor foreman"></div>
                <div class="field"><label for="co_due">Due back</label><input id="co_due" type="date" name="due_on" value="{{ old('due_on') }}" min="{{ now()->format('Y-m-d') }}"></div>
                <div class="field"><label for="co_notes">Notes</label><input id="co_notes" type="text" name="notes" maxlength="1000"></div>
                <div class="field"><button class="btn"><i class="fas fa-right-from-bracket"></i> Check out</button></div>
            </form>
            <details style="margin-top:.75rem"><summary>Send for repair, report lost or retire</summary>
                <div class="form-grid" style="margin-top:.5rem;align-items:end">
                    <form method="POST" action="{{ route('equipment.act', [$e, 'repair']) }}">@csrf<div class="field"><label for="rp_notes">What needs repairing</label><input id="rp_notes" name="notes" required minlength="3" maxlength="1000"></div><button class="btn secondary small">Send for repair</button></form>
                    <form method="POST" action="{{ route('equipment.act', [$e, 'lost']) }}">@csrf<div class="field"><label for="ls_notes">How it was lost</label><input id="ls_notes" name="notes" required minlength="3" maxlength="1000"></div><button class="btn danger small" data-confirm="Report {{ $e->asset_no }} lost? Management is notified.">Report lost</button></form>
                    <form method="POST" action="{{ route('equipment.act', [$e, 'retire']) }}">@csrf<div class="field"><label for="rt_notes">Why retire it</label><input id="rt_notes" name="notes" required minlength="3" maxlength="1000"></div><button class="btn danger small" data-confirm="Retire {{ $e->asset_no }}? This is final.">Retire</button></form>
                </div>
            </details>
            @break
        @case('checked_out')
            <h2>Return to {{ $e->homeStore->code }}</h2>
            <form method="POST" action="{{ route('equipment.act', [$e, 'check-in']) }}" class="form-grid" style="align-items:end">
                @csrf
                <div class="field"><label for="ci_cond">Condition on return</label><select id="ci_cond" name="condition" required>@foreach($conditions as $k => $v)<option value="{{ $k }}" @selected($k === $e->condition)>{{ $v }}</option>@endforeach</select></div>
                <div class="field"><label for="ci_notes">Notes <span class="muted">(required if damaged)</span></label><input id="ci_notes" type="text" name="notes" maxlength="1000"></div>
                <div class="field"><button class="btn"><i class="fas fa-right-to-bracket"></i> Record return</button></div>
            </form>
            <p class="hint">Returned damaged? It goes straight to maintenance.</p>
            <form method="POST" action="{{ route('equipment.act', [$e, 'lost']) }}" class="form-grid" style="align-items:end">@csrf<div class="field"><label for="ls2_notes">Not coming back? How was it lost</label><input id="ls2_notes" name="notes" required minlength="3" maxlength="1000"></div><div class="field"><button class="btn danger small" data-confirm="Report {{ $e->asset_no }} lost? Management is notified.">Report lost</button></div></form>
            @break
        @case('maintenance')
            <h2>Back from repair</h2>
            <form method="POST" action="{{ route('equipment.act', [$e, 'repaired']) }}" class="form-grid" style="align-items:end">
                @csrf
                <div class="field"><label for="rd_cond">Condition now</label><select id="rd_cond" name="condition" required>@foreach(array_diff_key($conditions, ['damaged' => 1]) as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="field"><label for="rd_notes">Notes</label><input id="rd_notes" type="text" name="notes" maxlength="1000" placeholder="e.g. new motor, cost"></div>
                <div class="field"><button class="btn"><i class="fas fa-screwdriver-wrench"></i> Mark repaired</button></div>
            </form>
            <form method="POST" action="{{ route('equipment.act', [$e, 'retire']) }}" class="form-grid" style="align-items:end">@csrf<div class="field"><label for="rt2_notes">Beyond repair? Why retire it</label><input id="rt2_notes" name="notes" required minlength="3" maxlength="1000"></div><div class="field"><button class="btn danger small" data-confirm="Retire {{ $e->asset_no }}? This is final.">Retire</button></div></form>
            @break
        @case('lost')
            <h2>Found again</h2>
            <form method="POST" action="{{ route('equipment.act', [$e, 'found']) }}" class="form-grid" style="align-items:end">
                @csrf
                <div class="field"><label for="fd_cond">Condition</label><select id="fd_cond" name="condition" required>@foreach($conditions as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="field"><label for="fd_notes">Where it was found</label><input id="fd_notes" type="text" name="notes" maxlength="1000"></div>
                <div class="field"><button class="btn">Mark found</button></div>
            </form>
            <form method="POST" action="{{ route('equipment.act', [$e, 'retire']) }}" class="form-grid" style="align-items:end">@csrf<div class="field"><label for="rt3_notes">Write it off: reason</label><input id="rt3_notes" name="notes" required minlength="3" maxlength="1000"></div><div class="field"><button class="btn danger small" data-confirm="Write off {{ $e->asset_no }}? This is final.">Write off</button></div></form>
            @break
    @endswitch
</div>
@endif

<x-tabs id="equipment-show">
    <x-tab title="History" icon="fa-clock-rotate-left" :count="$e->movements->count()" name="history">
        <div class="table-wrap"><table>
            <thead><tr><th>When</th><th>What</th><th>Project</th><th>Holder</th><th>Due</th><th>Condition</th><th>Notes</th><th>By</th></tr></thead>
            <tbody>@forelse($e->movements->sortByDesc('id') as $m)
                <tr><td class="nowrap">{{ local_time($m->created_at, 'Y-m-d H:i') }}</td><td>{{ $m->typeLabel() }}</td><td>{{ $m->project?->code }}</td><td>{{ $m->holder?->name ?? $m->holder_name }}</td>
                    <td class="nowrap">{{ $m->due_on?->format('d M Y') }}</td><td>{{ $m->condition ? ($conditions[$m->condition] ?? $m->condition) : '' }}</td><td>{{ $m->notes }}</td><td>{{ $m->actor->name }}</td></tr>
            @empty <tr><td colspan="8" class="empty">No movements yet.</td></tr> @endforelse</tbody>
        </table></div>
    </x-tab>
    <x-tab title="Details" icon="fa-circle-info" name="details">
        <dl class="details">
            <dt>Bought on</dt><dd>{{ $e->purchased_on?->format('d M Y') ?? '-' }}</dd>
            @can('view-stock-value')<dt>Purchase cost</dt><dd>{{ $e->purchase_cost !== null ? ugx($e->purchase_cost).' '.currency() : '-' }}</dd>@endcan
            <dt>Label code</dt><dd><code>{{ $e->labelCode() }}</code></dd>
            <dt>Notes</dt><dd>{{ $e->notes ?: '-' }}</dd>
        </dl>
    </x-tab>
</x-tabs>
@endsection
