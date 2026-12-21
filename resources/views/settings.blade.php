@extends('layouts.app')
@section('title', 'Settings')
@section('content')
<div class="page-head"><div><h1>Company settings</h1><p>Branding, contact details, currency and approval limits.</p></div></div>

<x-stats :cards="[
    ['Currency', $currentCurrency, 'fa-money-bill-wave', 'navy', '#finance'],
    ['Appearance', \App\Support\Theme::isDefault() ? 'Default' : 'Custom', 'fa-swatchbook', '', '#appearance'],
    ['Logo / favicon', ($logoPath ? 'Logo' : 'No logo').' · '.($faviconPath ? 'Favicon' : 'No favicon'), 'fa-image', $logoPath && $faviconPath ? '' : 'gold', '#branding'],
    ['PO owner limit ('.currency().')', ugx($values['po_owner_threshold'] ?? \App\Services\PurchasingService::DEFAULT_OWNER_THRESHOLD), 'fa-scale-balanced', 'gold', '#finance'],
]" />

<form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data">
    @csrf @method('PUT')
<x-tabs id="settings">
    <x-tab title="Company" icon="fa-building" name="company">
        <div class="settings-pane">
            <div class="field"><label for="company_name">Company name</label><input id="company_name" type="text" name="company_name" value="{{ old('company_name', $values['company_name']) }}" required placeholder="e.g. Kemmy Construction Ltd"></div>
            <div class="field"><label for="company_address">Address</label><input id="company_address" type="text" name="company_address" value="{{ old('company_address', $values['company_address']) }}" placeholder="e.g. Plot 12, Kampala Road, Kampala"></div>
            <div class="form-grid">
                <div class="field"><label for="company_phone">Phone</label><input id="company_phone" type="text" name="company_phone" value="{{ old('company_phone', $values['company_phone']) }}" placeholder="e.g. +256 700 000000"></div>
                <div class="field"><label for="company_email">E-mail</label><input id="company_email" type="email" name="company_email" value="{{ old('company_email', $values['company_email']) }}" placeholder="e.g. info@company.co.ug"></div>
            </div>
            <div class="field"><label for="voucher_footer">Voucher footer text</label><input id="voucher_footer" type="text" name="voucher_footer" value="{{ old('voucher_footer', $values['voucher_footer']) }}" placeholder="Printed at the bottom of vouchers and POs"></div>
        </div>
    </x-tab>

    <x-tab title="Branding" icon="fa-palette" name="branding">
        <div class="settings-pane">
            <div class="field"><label for="app_subtitle">Subtitle (under the name in the sidebar)</label><input id="app_subtitle" type="text" name="app_subtitle" maxlength="60" value="{{ old('app_subtitle', $values['app_subtitle']) }}" placeholder="Store & Projects"></div>
            <div class="form-grid">
                <div class="field"><label for="logo">Logo (PNG/JPG, max 1 MB)</label>
                    @if($logoPath)<div class="brand-preview"><img src="{{ asset('storage/'.$logoPath) }}" alt="Current logo"></div>@endif
                    <input id="logo" type="file" name="logo" accept="image/png,image/jpeg">
                    @if($logoPath)<label class="check"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label>@endif
                    <p class="hint">Shown in the sidebar, on the sign-in page, vouchers and POs.</p></div>
                <div class="field"><label for="favicon">Favicon (PNG/ICO, max 256 KB)</label>
                    @if($faviconPath)<div class="brand-preview"><img src="{{ asset('storage/'.$faviconPath) }}" alt="Current favicon" style="height:32px"></div>@endif
                    <input id="favicon" type="file" name="favicon" accept="image/png,image/x-icon,.ico">
                    @if($faviconPath)<label class="check"><input type="checkbox" name="remove_favicon" value="1"> Remove current favicon</label>@endif
                    <p class="hint">The small icon in the browser tab. A square PNG of 64 x 64 works best.</p></div>
            </div>
        </div>
    </x-tab>

    <x-tab title="Appearance" icon="fa-swatchbook" name="appearance">
        <div class="settings-pane">
            <p class="hint" style="margin-top:0">Changes preview on this page as you pick them. Click <strong>Save settings</strong> to apply them for everyone.</p>
            <div class="theme-colors">
                @foreach(['theme_primary' => ['Primary colour', 'Sidebar and headings', '--navy'], 'theme_accent' => ['Accent colour', 'Highlights, badges and the active tab', '--gold'], 'theme_action' => ['Button colour', 'Buttons and links', '--teal']] as $key => [$label, $hint, $var])
                    <div class="field"><label for="{{ $key }}">{{ $label }}</label>
                        <div class="color-pick"><input id="{{ $key }}" type="color" name="{{ $key }}" value="{{ old($key, $theme[$key]) }}" data-theme-var="{{ $var }}"><code data-color-code>{{ old($key, $theme[$key]) }}</code></div>
                        <p class="hint">{{ $hint }}</p></div>
                @endforeach
            </div>
            <div class="form-grid">
                <div class="field"><label for="theme_font">Font</label><select id="theme_font" name="theme_font" data-theme-var="--font">
                    @foreach(\App\Support\Theme::fonts() as $k => [$label, $stack])<option value="{{ $k }}" data-css="{{ $stack }}" style="font-family: {{ $stack }}" @selected(old('theme_font', $theme['theme_font']) === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="theme_size">Text size</label><select id="theme_size" name="theme_size" data-theme-var="--base-size">
                    @foreach(\App\Support\Theme::SIZES as $k => [$label, $px])<option value="{{ $k }}" data-css="{{ $px }}" @selected(old('theme_size', $theme['theme_size']) === $k)>{{ $label }} ({{ $px }})</option>@endforeach</select></div>
                <div class="field"><label for="theme_corners">Corners</label><select id="theme_corners" name="theme_corners" data-theme-var="--radius">
                    @foreach(\App\Support\Theme::CORNERS as $k => [$label, $r, $rs])<option value="{{ $k }}" data-css="{{ $r }}" data-css-sm="{{ $rs }}" @selected(old('theme_corners', $theme['theme_corners']) === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="theme_sidebar">Sidebar style</label><select id="theme_sidebar" name="theme_sidebar">
                    @foreach(\App\Support\Theme::SIDEBARS as $k => $label)<option value="{{ $k }}" @selected(old('theme_sidebar', $theme['theme_sidebar']) === $k)>{{ $label }}</option>@endforeach</select>
                    <p class="hint">The sidebar style shows after saving.</p></div>
            </div>
            <div class="field custom-font">
                <label>Custom font</label>
                @if($customFont)
                    <div class="custom-font-row"><span style="font-family: {{ \App\Support\CustomFont::stack($customFont['family']) }}; font-size: 1.15rem">{{ $customFont['family'] }} <span class="muted">- The quick brown fox jumps over the lazy dog</span></span>
                        <button type="submit" form="font-remove" class="btn small secondary" data-confirm="Remove the custom font {{ $customFont['family'] }}? Everyone goes back to the system font." data-confirm-ok="Yes, remove"><i class="fas fa-trash-can"></i> Remove</button></div>
                    <p class="hint">Pick <strong>{{ $customFont['family'] }} (custom)</strong> in the Font list above to use it. Adding another font replaces this one.</p>
                @else
                    <p class="hint" style="margin-top:0">Add a font family such as Lato, Open Sans or Poppins. It is stored on this server, so pages stay fast and private.</p>
                @endif
                <div class="actions">
                    <button type="button" class="btn small secondary" data-modal-target="#font-google"><i class="fab fa-google"></i> Add from Google Fonts</button>
                    <button type="button" class="btn small secondary" data-modal-target="#font-upload"><i class="fas fa-upload"></i> Upload font files</button>
                </div>
            </div>
            <div class="theme-preview" aria-hidden="true">
                <span class="btn small"><i class="fas fa-floppy-disk"></i> Button</span>
                <span class="btn small gold"><i class="fas fa-star"></i> Accent</span>
                <span class="btn small secondary">Secondary</span>
                <a>A link</a> <span class="badge approved">Approved</span> <span class="badge pending">Pending</span>
            </div>
            <label class="check" style="margin-top:.75rem"><input type="checkbox" name="reset_theme" value="1"> Restore the default look (navy, gold and teal) when saving</label>
        </div>
    </x-tab>

    <x-tab title="Currency & approvals" icon="fa-coins" name="finance">
        <div class="settings-pane">
            <div class="field"><label for="currency">Company currency</label>
                <select id="currency" name="currency" required>
                    @foreach(\App\Support\Currency::LIST as $code => [$label, $decimals])
                        <option value="{{ $code }}" @selected(old('currency', $currentCurrency) === $code)>{{ $code }} - {{ $label }}</option>
                    @endforeach
                </select>
                <p class="hint">Used for every amount label, voucher, PO, report and export. Changing it relabels amounts only: stored figures are <strong>not</strong> converted, so set it once before go-live.</p></div>
            <div class="field"><label for="po_owner_threshold">Purchase orders above this value ({{ currency() }}) need the Owner/Admin</label><input id="po_owner_threshold" type="number" min="0" step="1" name="po_owner_threshold" value="{{ old('po_owner_threshold', $values['po_owner_threshold'] ?? \App\Services\PurchasingService::DEFAULT_OWNER_THRESHOLD) }}" placeholder="e.g. 5,000,000">
                <p class="hint">Below it, the Overall Manager may approve. Nobody approves a PO they raised.</p></div>
        </div>
    </x-tab>

    <x-tab title="Mobile app" icon="fa-mobile-screen" name="mobile">
        <div class="settings-pane">
            <div class="field"><label for="mobile_api_url">App API address</label><input id="mobile_api_url" type="url" name="mobile_api_url" maxlength="255" value="{{ old('mobile_api_url', $values['mobile_api_url']) }}" placeholder="{{ url('/api/v1') }}">
                <p class="hint">Where the mobile app sends its requests, e.g. <code>https://store.example.com/api/v1</code>. Leave empty to keep apps on the address they already use (this server is <code>{{ url('/api/v1') }}</code>).</p>
                <p class="hint">When you change it, each app checks that the new address answers, then switches the next time it is opened. People may need to sign in again if the new server has its own accounts. Keep this server running until everyone has moved.</p></div>
        </div>
    </x-tab>

    <x-tab title="Security" icon="fa-shield-halved" name="security">
        <div class="settings-pane">
            <input type="hidden" name="two_factor_roles_sent" value="1">
            <fieldset><legend>Roles that must use two-step sign-in</legend>
                <p class="hint">People in these roles enter a code from an authenticator app after their password. Those who have not set it up are asked to at their next sign-in, before they can do anything else. Passkey (fingerprint / face) sign-in counts as two-step already. Recommended: the people who approve or pay money.</p>
                @foreach(\App\Enums\Role::cases() as $r)
                    <label class="check"><input type="checkbox" name="two_factor_roles[]" value="{{ $r->value }}" @checked(in_array($r->value, old('two_factor_roles', $twoFactorRoles), true))> {{ $r->label() }}@if(in_array($r, \App\Support\TwoFactor::RECOMMENDED, true)) <span class="muted">(recommended)</span>@endif</label>
                @endforeach
            </fieldset>
            <input type="hidden" name="proof_settings_sent" value="1">
            <fieldset><legend>Photo proof</legend>
                <label class="check"><input type="checkbox" name="require_delivery_photo" value="1" @checked(old('require_delivery_photo', \App\Services\PhotoProof::deliveryPhotoRequired()))> Purchases cannot be received without a photo of the signed delivery note</label>
                <p class="hint">Applies to goods receipts and GRNs against purchase orders, on the web and in the mobile app. Photos can always be added later from the receipt's Photos tab.</p>
            </fieldset>
        </div>
    </x-tab>

    <x-tab title="Expense categories" icon="fa-tags" name="categories" :count="$expenseCategories->count()">
        <p>Expense categories are now managed with item categories and units under <strong>Catalog setup</strong>, where you can add, edit, deactivate and delete them.</p>
        <a class="btn small" href="{{ route('catalog.setup') }}#expense-categories"><i class="fas fa-arrow-right"></i> Open Catalog setup</a>
    </x-tab>
</x-tabs>
    <div class="form-save"><button class="btn"><i class="fas fa-floppy-disk"></i> Save settings</button></div>
</form>

@if($customFont)<link rel="stylesheet" href="{{ \App\Support\CustomFont::cssUrl() }}">@endif
<form id="font-remove" method="POST" action="{{ route('settings.font.destroy') }}" hidden>@csrf @method('DELETE')</form>

<template id="font-google" data-title="Add a font from Google Fonts">
    <form method="POST" action="{{ route('settings.font.store') }}">@csrf
        <input type="hidden" name="source" value="google">
        <p class="muted" style="margin-top:0">Type the family name exactly as on <strong>fonts.google.com</strong>. The server downloads the regular and bold styles once and serves them itself; users' browsers never contact Google.</p>
        <div class="field"><label for="font_family_google">Font family</label><input id="font_family_google" type="text" name="family" required maxlength="40" placeholder="e.g. Lato"></div>
        <input type="hidden" name="use_now" value="0"><label class="check field"><input type="checkbox" name="use_now" value="1" checked> Use it straight away</label>
        <button class="btn"><i class="fas fa-download"></i> Download &amp; add font</button>
    </form>
</template>
<template id="font-upload" data-title="Upload font files">
    <form method="POST" action="{{ route('settings.font.store') }}" enctype="multipart/form-data">@csrf
        <input type="hidden" name="source" value="upload">
        <p class="muted" style="margin-top:0">Use this for fonts that are not on Google Fonts, or if the server cannot reach the internet. Accepted: .woff2 (best), .woff or .ttf, max 2 MB each. Make sure your licence allows web use.</p>
        <div class="field"><label for="font_family_upload">Font family name</label><input id="font_family_upload" type="text" name="family" required maxlength="40" placeholder="e.g. Lato"></div>
        <div class="form-grid">
            <div class="field"><label for="font_regular">Regular style</label><input id="font_regular" type="file" name="regular" accept=".woff2,.woff,.ttf" required></div>
            <div class="field"><label for="font_bold">Bold style (optional)</label><input id="font_bold" type="file" name="bold" accept=".woff2,.woff,.ttf"></div>
        </div>
        <input type="hidden" name="use_now" value="0"><label class="check field"><input type="checkbox" name="use_now" value="1" checked> Use it straight away</label>
        <button class="btn"><i class="fas fa-upload"></i> Upload &amp; add font</button>
    </form>
</template>
@endsection
