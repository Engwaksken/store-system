{{-- Accounting tab of the Integrations page. $acct from AccountingSettings::viewData(). --}}
@php($providers = \App\Services\Accounting\AccountingSettings::PROVIDERS)
@php($mappings = \App\Services\Accounting\AccountingSettings::MAPPINGS)
@php($current = old('provider', $acct['provider']))
<x-tab title="Accounting" icon="fa-calculator" name="accounting" :count="$acct['counts']['failed'] ?: null">
    <x-stats :cards="[
        ['Package', $acct['provider'] ? $providers[$acct['provider']] : 'Not chosen', 'fa-calculator', 'navy', '#acct-setup'],
        ['Status', $acct['ready'] ? 'Ready' : ($acct['provider'] && $acct['per'][$acct['provider']]['connected'] ? 'Map the accounts' : 'Not connected'), 'fa-plug', $acct['ready'] ? '' : 'gold', '#acct-setup'],
        ['Sent', number_format($acct['counts']['synced']), 'fa-circle-check', '', '#acct-log'],
        ['Waiting / failed', ($acct['pending'] ?? '-').' / '.$acct['counts']['failed'], 'fa-clock', $acct['counts']['failed'] ? 'bad' : '', '#acct-log'],
    ]" />
    <p class="hint">Supplier invoices that passed the three-way match (or whose exception was approved), supplier payments and cash expenses are sent to your accounting package, one way. Each document is sent once; the package stays the place for tax returns and the full ledger.</p>

    @php($next = collect($acct['steps'])->firstWhere('done', false))
    <section class="setup-box setup-steps" id="acct-setup" aria-labelledby="acct-steps-h">
        <h2 id="acct-steps-h">Setup checklist <span class="muted">{{ collect($acct['steps'])->where('done', true)->count() }} of {{ count($acct['steps']) }} done</span></h2>
        <ol>
            @foreach($acct['steps'] as $step)
                <li class="{{ $step['done'] ? 'done' : ($step === $next ? 'next' : '') }}" data-step="{{ $step['key'] }}">
                    <i class="fas {{ $step['done'] ? 'fa-circle-check' : ($step === $next ? 'fa-circle-arrow-right' : 'fa-circle') }}" aria-hidden="true"></i>
                    <div><strong>{{ $step['title'] }}</strong>
                        <span class="sr-only">{{ $step['done'] ? '(done)' : ($step === $next ? '(next step)' : '(to do)') }}</span>
                        @unless($step['done'])<span class="hint">{{ $step['hint'] }}</span>@endunless</div>
                </li>
            @endforeach
        </ol>
        @unless($next)<p class="text-ok"><i class="fas fa-circle-check"></i> All set. Documents are sent as they are approved; check the sync log for any failures.</p>@endunless
    </section>

    <details class="setup-box setup-guide" @if(! $acct['ready']) open @endif>
        <summary><strong>How to set it up{{ $current ? ': '.$providers[$current] : '' }}</strong></summary>
        @if(! $current || $current === 'quickbooks')
            <h3>QuickBooks Online</h3>
            <ol>
                <li>Sign in at <strong>developer.intuit.com</strong> with an Intuit account and open <em>Dashboard → Create an app</em>. Choose <em>QuickBooks Online and Payments</em> and tick the <em>Accounting</em> scope.</li>
                <li>Open <em>Keys &amp; credentials</em>. Use the <em>Development</em> keys to try it on Intuit's sandbox company first; the <em>Production</em> keys appear after Intuit's short app questionnaire.</li>
                <li>Under <em>Redirect URIs</em> add exactly: <code>{{ $acct['redirect_uri'] }}</code> (Production keys need this site on <code>https://</code>).</li>
                <li>Here, choose QuickBooks Online, paste the <em>Client ID</em> and <em>Client secret</em>, set <em>Environment</em> to match the keys (Sandbox or Production) and press Save.</li>
                <li>Press <em>Connect QuickBooks Online</em>, sign in as a QuickBooks admin, pick the company and approve.</li>
                <li>Suppliers are created as Vendors in QuickBooks the first time one of their invoices is sent; an existing vendor with the same name is reused.</li>
            </ol>
        @endif
        @if(! $current || $current === 'sage')
            <h3>Sage Business Cloud Accounting</h3>
            <ol>
                <li>Sign in at <strong>developerselfservice.sageone.com</strong> and press <em>Create App</em>.</li>
                <li>Give it a name and contact e-mail, and set the <em>Callback URL</em> to exactly: <code>{{ $acct['redirect_uri'] }}</code></li>
                <li>Copy the <em>Client ID</em> and <em>Client Secret</em> it shows, paste them here (after choosing Sage) and press Save.</li>
                <li>Optional: if your invoices carry VAT, enter Sage's <em>Tax rate ID</em> (for example <code>GB_STANDARD</code>); leave it empty otherwise.</li>
                <li>Press <em>Connect Sage Business Cloud Accounting</em>, sign in to Sage and approve. The account's lead business is used.</li>
                <li>For the bank or cash account, choose one of the entries starting <em>Bank:</em>. Suppliers are created as Sage supplier contacts when first needed.</li>
            </ol>
        @endif
        @if(! $current || $current === 'tally')
            <h3>TallyPrime / Tally.ERP 9</h3>
            <ol>
                <li>On the computer that runs Tally: in <strong>TallyPrime</strong> open <em>Help (F1) → Settings → Connectivity → Client/Server configuration</em>; in <strong>Tally.ERP 9</strong> open <em>F12 Configure → Advanced Configuration</em>.</li>
                <li>Set <em>TallyPrime acts as</em> (or <em>Tally.ERP 9 is acting as</em>) to <strong>Both</strong>, set <em>Port</em> to <strong>9000</strong>, accept, and restart Tally.</li>
                <li>Allow incoming connections on that port in the Windows firewall of the Tally computer. This server must reach it on the office network or over a VPN; Tally on someone's laptop at home will not work.</li>
                <li>Keep Tally open with the company loaded whenever documents should be sent. Sending fails (and is retried) while Tally is closed.</li>
                <li>Here, choose Tally and enter the computer's name or IP (for example <code>192.168.1.20</code>), the port and the company name <strong>exactly</strong> as Tally shows it. Save, then press <em>Test connection</em>.</li>
                <li>Mapping uses ledger names. The purchases ledger should sit under <em>Purchase Accounts</em>, the bank or cash ledger under <em>Bank Accounts</em> or <em>Cash-in-Hand</em>, and the site expenses ledger under <em>Indirect</em> or <em>Direct Expenses</em>. Supplier ledgers are created under <em>Sundry Creditors</em> automatically.</li>
            </ol>
        @endif
        <h3>For every package</h3>
        <ul>
            <li>Automatic sync needs the server's scheduler running (<code>php artisan schedule:run</code> every minute, see the deployment guide). <em>Sync now</em> works without it.</li>
            <li>Only supplier invoices that passed the three-way match (or whose exception was approved), supplier payments and expenses are sent, each once. Nothing is read back from the package.</li>
            <li>If a document fails, the package's own message appears in the sync log. Fix the cause in the package (for example a missing ledger) and press <em>Retry</em>.</li>
        </ul>
    </details>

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

        <h2 id="acct-log">Sync log</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Document</th><th>Result</th><th>ID in {{ $providers[$acct['provider']] }}</th><th>Tries</th><th>Last try</th><th></th></tr></thead>
            <tbody>@forelse($acct['log'] as $row)
                <tr><td>{{ $row->documentLabel() }}</td>
                    <td>@if($row->status === 'synced')<span class="badge approved">Sent</span>@else<span class="badge rejected">Failed</span> <span class="muted">{{ \Illuminate\Support\Str::limit($row->last_error, 140) }}</span>@endif</td>
                    <td>{{ $row->external_id }}</td><td>{{ $row->attempts }}</td><td class="nowrap">{{ local_time($row->updated_at, 'd M H:i') }}</td>
                    <td class="right">@if($row->status === 'failed')<form method="POST" action="{{ route('integrations.accounting.retry', $row) }}" class="inline-form">@csrf<button class="btn small secondary">Retry</button></form>@endif</td></tr>
            @empty <tr><td colspan="6" class="empty">Nothing sent yet.</td></tr> @endforelse</tbody>
        </table></div>
    @endif
</x-tab>
