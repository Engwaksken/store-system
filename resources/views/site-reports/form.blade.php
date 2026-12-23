@extends('layouts.app')
@php
    $editing = $report->exists;
    $lines = $editing ? $report->lines->keyBy('item_id') : collect();
    $hints = [
        'work_done' => 'What was done, and where on site.',
        'successes' => 'What went well: milestones reached, work ahead of plan, no accidents...',
        'challenges' => 'What slowed the work: missing materials, rain, breakdowns, accidents...',
        'next_plan' => 'What is planned next, and what is needed for it.',
    ];
@endphp
@section('title', $editing ? 'Edit '.$report->report_no : 'New site report')
@section('content')
<div class="page-head"><div><x-back-link :href="$editing ? route('site-reports.show', $report) : route('site-reports.index')">{{ $editing ? $report->report_no : 'Site reports' }}</x-back-link>
    <h1>{{ $report->typeLabel() }} site report</h1>
    <p>@if($project){{ $project->code }} · {{ $project->name }} · <strong>{{ $report->periodLabel() }}</strong>@else Choose the site first. @endif</p></div></div>

@if($editing && $report->status === 'returned')
    <div class="alert bad"><i class="fas fa-rotate-left"></i> Returned by {{ $report->reviewer?->name }}: <strong>{{ $report->review_comment }}</strong></div>
@endif

@unless($editing)
<form method="GET" action="{{ route('site-reports.create') }}" class="card">
    <div class="form-grid">
        <div class="field"><label for="project_id">Site (project)</label><select id="project_id" name="project_id" data-autosubmit required><option value="">Select</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected($project?->id === $p->id)>{{ $p->code }} - {{ $p->name }}</option>@endforeach</select></div>
        <div class="field"><label for="type">Report</label><select id="type" name="type" data-autosubmit>@foreach(\App\Models\SiteReport::TYPES as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach</select></div>
        <div class="field"><label for="date">{{ $type === 'daily' ? 'Day' : 'Any day in the '.($type === 'weekly' ? 'week' : 'month') }}</label><input id="date" type="date" name="date" value="{{ $date }}" max="{{ $today }}" data-autosubmit></div>
    </div>
    <noscript><button class="btn secondary">Open</button></noscript>
</form>
@endunless

@if($project)
<form method="POST" action="{{ $editing ? route('site-reports.update', $report) : route('site-reports.store') }}" enctype="multipart/form-data">
    @csrf
    @if($editing) @method('PUT') <input type="hidden" name="seen_at" value="{{ $report->updated_at?->toIso8601String() }}">
    @else @include('partials.idem')
        <input type="hidden" name="project_id" value="{{ $project->id }}"><input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="date" value="{{ $date }}">
    @endif

    @if($type === 'daily')
    <div class="card">
        <div class="card-head"><span class="card-icon"><i class="fas fa-cubes" aria-hidden="true"></i></span><div><h2>Materials used today and balance on site</h2>
        <p>On site = left from the day before + issued to the site - returned to store. Enter what was used: what is left is calculated. If you counted it and the figure differs, type your count over it.</p></div></div>
        @if($rows->isEmpty())
            <p class="empty">No materials have been issued to this site up to this day.</p>
        @else
        @include('partials.material-legend')
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Material</th><th class="num">Before</th><th class="num">Received</th><th class="num">Returned</th><th class="num">On site</th><th>Used</th><th>Counted left <span class="muted">(optional)</span></th><th>Note</th></tr></thead>
            <tbody>@foreach($rows->values() as $i => $row)
                @php($line = $lines->get($row->item->id))
                @php($unit = $row->item->unit->abbreviation)
                <tr>
                    <td><strong>{{ $row->item->name }}</strong> <small class="muted">{{ $unit }}</small>
                        <x-material-bar :available="bcsub(bcadd($row->opening, $row->received, 3), $row->returned, 3)" :used="old('lines.'.$i.'.used_qty', $line?->used_qty)" :left="old('lines.'.$i.'.counted_qty', $line?->counted_qty)" live /><input type="hidden" name="lines[{{ $i }}][item_id]" value="{{ $row->item->id }}"></td>
                    <td class="num">{{ qty($row->opening) }}</td><td class="num">{{ qty($row->received) }}</td><td class="num">{{ qty($row->returned) }}</td>
                    <td class="num"><strong>{{ qty(bcsub(bcadd($row->opening, $row->received, 3), $row->returned, 3)) }}</strong></td>
                    <td><input type="number" step="any" min="0" inputmode="decimal" name="lines[{{ $i }}][used_qty]" value="{{ old("lines.$i.used_qty", $line && (float) $line->used_qty > 0 ? (float) $line->used_qty : '') }}" style="min-width:6rem" aria-label="{{ $row->item->name }} used, {{ $unit }}"></td>
                    <td><input type="number" step="any" min="0" inputmode="decimal" name="lines[{{ $i }}][counted_qty]" value="{{ old("lines.$i.counted_qty", $line?->counted_qty !== null ? (float) $line->counted_qty : '') }}" style="min-width:6rem" aria-label="{{ $row->item->name }} counted on site, {{ $unit }}"></td>
                    <td><input type="text" maxlength="500" name="lines[{{ $i }}][note]" value="{{ old("lines.$i.note", $line?->note) }}" style="min-width:10rem" aria-label="Note on {{ $row->item->name }}"></td>
                </tr>
            @endforeach</tbody>
        </table></div>
        <p class="hint">A note is needed when more was used than was on site, or the count differs from what should be left.</p>
        @endif
    </div>
    @else
    <div class="card">
        <div class="card-head"><span class="card-icon"><i class="fas fa-calendar-check" aria-hidden="true"></i></span><div><h2>Daily reports in this {{ $type === 'weekly' ? 'week' : 'month' }}</h2>
        @if($dailies->isNotEmpty())<p>{{ $dailies->count() }} submitted: {{ $dailies->map(fn ($d) => $d->period_start->format('D j M'))->implode(', ') }}. The materials used, the balance and the photos are added up from them; the text below starts with what they say, so shorten it as you like.</p>@endif</div></div>
        @if($dailies->isEmpty())
            <p class="empty">No daily report was submitted for this period, so there are no materials to add up. You can still write the report.</p>
        @endif
    </div>
    @endif

    <div class="card">
        <div class="card-head"><span class="card-icon"><i class="fas fa-pen-to-square" aria-hidden="true"></i></span><h2>Report</h2></div>
        <div class="form-grid">
            <div class="field"><label for="workers">Workers on site <span class="muted">(optional)</span></label><input id="workers" type="number" min="0" step="1" name="workers" value="{{ old('workers', $report->workers) }}"></div>
            <div class="field"><label for="weather">Weather <span class="muted">(optional)</span></label><input id="weather" type="text" maxlength="100" name="weather" value="{{ old('weather', $report->weather) }}" placeholder="e.g. Rain from 2 pm"></div>
        </div>
        @foreach(\App\Models\SiteReport::SECTIONS as $field => $label)
            <div class="field"><label for="{{ $field }}">{{ $label }} @if($field !== 'work_done')<span class="muted">(optional)</span>@endif</label>
                <textarea id="{{ $field }}" name="{{ $field }}" rows="{{ $type === 'daily' ? 3 : 6 }}" maxlength="{{ \App\Services\SiteReportService::TEXT_MAX }}">{{ old($field, $report->{$field}) }}</textarea>
                <span class="hint">{{ $hints[$field] }}</span></div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-head"><span class="card-icon"><i class="fas fa-camera" aria-hidden="true"></i></span><div><h2>Photos</h2>
        @if($type === 'daily')<p>When materials were used, add a photo of the balance left on site or of the materials used.</p>@endif</div></div>
        {{-- Folded: on a slow connection the pictures load only when somebody opens them. --}}
        @if($editing && $report->photos->isNotEmpty())<details class="photo-have"><summary>{{ $report->photos->count() }} already on the report: {{ $report->photos->countBy(fn ($p) => $p->kindLabel())->map(fn ($n, $k) => "$k ($n)")->implode(', ') }}.</summary>@include('partials.photo-grid', ['photos' => $report->photos])</details>@endif
        <div class="photo-picks">
            @foreach(\App\Models\DocumentPhoto::KINDS_FOR[\App\Models\SiteReport::class] as $kind)
                <div class="photo-pick"><label for="photos_{{ $kind }}"><i class="fas {{ ['balance' => 'fa-scale-balanced', 'used' => 'fa-cubes', 'progress' => 'fa-building', 'challenge' => 'fa-triangle-exclamation'][$kind] ?? 'fa-image' }}" aria-hidden="true"></i> {{ \App\Models\DocumentPhoto::KINDS[$kind] }}</label>
                    <input id="photos_{{ $kind }}" type="file" name="photos_{{ $kind }}[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple>
                    @error("photos_$kind")<span class="error">{{ $message }}</span>@enderror @error("photos_$kind.*")<span class="error">{{ $message }}</span>@enderror</div>
            @endforeach
        </div>
        <span class="hint">Up to 4 of each at a time, 8 MB each.</span>
    </div>

    <div class="actions form-actions">
        <button class="btn" name="action" value="submit"><i class="fas fa-paper-plane"></i> Submit report</button>
        <button class="btn secondary" name="action" value="draft"><i class="fas fa-floppy-disk"></i> Save draft</button>
    </div>
</form>
@elseif($projects->isEmpty())
    <div class="alert warn">You are not assigned to an open project.</div>
@endif
@endsection
