{{-- Accounting tab of the Integrations page. $acct from AccountingSettings::viewData(). --}}
@php($providers = \App\Services\Accounting\AccountingSettings::PROVIDERS)
@php($mappings = \App\Services\Accounting\AccountingSettings::MAPPINGS)
@php($current = old('provider', $acct['provider']))
<x-tab title="Accounting" icon="fa-calculator" name="accounting" :count="$acct['counts']['failed'] ?: null">
    <x-stats :cards="[
        ['Package', $acct['provider'] ? $providers[$acct['provider']] : 'Not chosen', 'fa-calculator', 'navy'],
        ['Status', $acct['ready'] ? 'Ready' : ($acct['provider'] && $acct['per'][$acct['provider']]['connected'] ? 'Map the accounts' : 'Not connected'), 'fa-plug', $acct['ready'] ? '' : 'gold'],
        ['Sent', number_format($acct['counts']['synced']), 'fa-circle-check'],
        ['Waiting / failed', ($acct['pending'] ?? '-').' / '.$acct['counts']['failed'], 'fa-clock', $acct['counts']['failed'] ? 'bad' : ''],
    ]" />
    <p class="hint">Supplier invoices that passed the three-way match (or whose exception was approved), supplier payments and cash expenses are sent to your accounting package, one way. Each document is sent once; the package stays the place for tax returns and the full ledger.</p>

    <form method="POST" action="{{ route('integrations.accounting.update') }}" class="settings-pane" autocomplete="off" data-acct-form>
        @csrf @method('PUT')
        <fieldset><legend>Accounting package</legend>
            <label class="check"><input type="radio" name="provider" value="" @checked(! $current)> None</label>
            @foreach($providers as $k => $label)
                <label class="check"><input type="radio" name="provider" value="{{ $k }}" @checked($current === $k)> {{ $label }}@if($acct['per'][$k]['connected']) <span class="badge approved">connected</span>@endif</label>
            @endforeach
            <p class="hint">Choose the package and press Save: its connection settings then appear here.</p>
        </fieldset>

        @foreach($providers as $k => $label)
            @php($p = $acct['per'][$k])
            @continue($current !== $k)
            <fieldset><legend>{{ $label }}: connection</legend>
                @if($k === 'tally')
                    <div class="form-grid">
                        <div class="field"><label for="tally_host">Tally computer (name or IP)</label><input id="tally_host" name="host" value="{{ old('host', $p['host']) }}" maxlength="255" placeholder="e.g. 192.168.1.20"></div>
                        <div class="field"><label for="tally_port">Port</label><input id="tally_port" name="port" type="number" min="1" max="65535" value="{{ old('port', $p['port']) }}"></div>
                        <div class="field"><label for="tally_company">Company name in Tally</label><input id="tally_company" name="company" value="{{ old('company', $p['company']) }}" maxlength="255" placeholder="Exactly as shown in Tally"></div>
                    </div>
                    <p class="hint">In TallyPrime: <em>Help &gt; Settings &gt; Connectivity</em>, set <em>TallyPrime acts as</em> to <em>Both</em> (or Server) and note the port (9000). Keep Tally open with the company loaded; this server must be able to reach that computer on the network.</p>
                @else
                    <div class="form-grid">
                        <div class="field"><label for="acct_client_id">Client ID</label><input id="acct_client_id" name="client_id" value="{{ old('client_id', $p['client_id']) }}" maxlength="255"></div>
                        <div class="field"><label for="acct_client_secret">Client secret @if($p['has_secret'])<span class="muted">(saved; leave empty to keep)</span>@endif</label><input id="acct_client_secret" type="password" name="client_secret" maxlength="500" autocomplete="new-password" placeholder="{{ $p['has_secret'] ? '••••••••' : '' }}"></div>
                        @if($k === 'quickbooks')
                            <div class="field"><label for="acct_env">Environment</label><select id="acct_env" name="environment"><option value="production" @selected($p['environment'] === 'production')>Production (real company)</option><option value="sandbox" @selected($p['environment'] === 'sandbox')>Sandbox (test company)</option></select></div>
                        @else
                            <div class="field"><label for="acct_tax">Tax rate ID <span class="muted">(optional)</span></label><input id="acct_tax" name="tax_rate_id" value="{{ old('tax_rate_id', \App\Services\Accounting\AccountingSettings::get('tax_rate_id', 'sage')) }}" maxlength="100" placeholder="e.g. GB_STANDARD"></div>
                        @endif
                    </div>
                    <p class="hint">Create an app at {{ $k === 'quickbooks' ? 'developer.intuit.com (Accounting scope)' : 'developerselfservice.sageone.com' }} and add this redirect URI: <code>{{ \App\Http\Controllers\AccountingIntegrationController::redirectUri() }}</code>. Save, then press <em>Connect</em> and approve access.</p>
                    @if($p['connected'])<p><span class="badge approved">Connected</span> {{ $p['company_name'] }}</p>@endif
                @endif
            </fieldset>
            <fieldset><legend>{{ $label }}: accounts</legend>
                <div class="form-grid">
                    @foreach($mappings as $mk => [$mlabel, $mhint])
                        <div class="field"><label for="map_{{ $mk }}">{{ $mlabel }}</label>
                            @if($p['accounts'])
                                <select id="map_{{ $mk }}" name="mappings[{{ $mk }}]"><option value="">Choose</option>@foreach($p['accounts'] as $id => $name)<option value="{{ $id }}" @selected((string) old("mappings.$mk", $p['mappings'][$mk]) === (string) $id)>{{ $name }}</option>@endforeach</select>
                            @else
                                <input id="map_{{ $mk }}" name="mappings[{{ $mk }}]" value="{{ old("mappings.$mk", $p['mappings'][$mk]) }}" maxlength="255" placeholder="{{ $k === 'tally' ? 'Ledger name' : 'Account ID' }}">
                            @endif
                            <span class="hint">{{ $mhint }}</span></div>
                    @endforeach
                </div>
                @unless($p['accounts'])<p class="hint">After connecting, press <em>Load accounts</em> to pick from a list.</p>@endunless
            </fieldset>
        @endforeach

        <fieldset><legend>When to send</legend>
            <label class="check"><input type="hidden" name="auto_sync" value="0"><input type="checkbox" name="auto_sync" value="1" @checked(old('auto_sync', $acct['auto']))> Send automatically every 15 minutes</label>
            <div class="field" style="max-width:260px"><label for="sync_from">Only documents dated from</label><input id="sync_from" type="date" name="sync_from" value="{{ old('sync_from', $acct['sync_from']) }}"></div>
            <p class="hint">Older documents are never sent, so connecting does not post history that is already in the books.</p>
        </fieldset>
        <button class="btn"><i class="fas fa-floppy-disk"></i> Save</button>
    </form>

    @if($acct['provider'])
        <div class="actions" style="margin:1rem 0">
            @if(in_array($acct['provider'], ['quickbooks', 'sage'], true))
                @if($acct['per'][$acct['provider']]['connected'])
                    <form method="POST" action="{{ route('integrations.accounting.disconnect', $acct['provider']) }}" class="inline-form">@csrf<button class="btn secondary" data-confirm="Disconnect {{ $providers[$acct['provider']] }}? Nothing more is sent until you connect again.">Disconnect</button></form>
                @else
                    <a class="btn" href="{{ route('integrations.accounting.connect', $acct['provider']) }}"><i class="fas fa-link"></i> Connect {{ $providers[$acct['provider']] }}</a>
                @endif
            @endif
            @if($acct['per'][$acct['provider']]['connected'])
                <form method="POST" action="{{ route('integrations.accounting.test') }}" class="inline-form">@csrf<button class="btn secondary"><i class="fas fa-stethoscope"></i> Test connection</button></form>
                <form method="POST" action="{{ route('integrations.accounting.accounts') }}" class="inline-form">@csrf<button class="btn secondary"><i class="fas fa-list"></i> Load accounts</button></form>
            @endif
            @if($acct['ready'])
                <form method="POST" action="{{ route('integrations.accounting.sync') }}" class="inline-form">@csrf<button class="btn"><i class="fas fa-rotate"></i> Sync now</button></form>
            @endif
            @if($acct['counts']['failed'])
                <form method="POST" action="{{ route('integrations.accounting.retry-all') }}" class="inline-form">@csrf<button class="btn secondary">Retry all failed</button></form>
            @endif
        </div>

        <h2>Sync log</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Document</th><th>Result</th><th>ID in {{ $providers[$acct['provider']] }}</th><th>Tries</th><th>Last try</th><th></th></tr></thead>
            <tbody>@forelse($acct['log'] as $row)
                <tr><td>{{ $row->documentLabel() }}</td>
                    <td>@if($row->status === 'synced')<span class="badge approved">Sent</span>@else<span class="badge rejected">Failed</span> <span class="muted">{{ \Illuminate\Support\Str::limit($row->last_error, 140) }}</span>@endif</td>
                    <td>{{ $row->external_id }}</td><td>{{ $row->attempts }}</td><td class="nowrap">{{ $row->updated_at->format('d M H:i') }}</td>
                    <td class="right">@if($row->status === 'failed')<form method="POST" action="{{ route('integrations.accounting.retry', $row) }}" class="inline-form">@csrf<button class="btn small secondary">Retry</button></form>@endif</td></tr>
            @empty <tr><td colspan="6" class="empty">Nothing sent yet.</td></tr> @endforelse</tbody>
        </table></div>
    @endif
</x-tab>
