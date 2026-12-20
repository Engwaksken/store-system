@extends('layouts.app')
@section('title', $user->exists ? 'Edit user' : 'Add user')
@section('content')
<div class="page-head"><div><h1>{{ $user->exists ? 'Edit user' : 'Add user' }}</h1>
    <p>{{ $user->exists ? 'Change the role, projects or status. Users are deactivated, never deleted.' : 'The person receives an e-mail with their sign-in details and a temporary password, and must change it at first sign-in.' }}</p></div></div>
<div class="card" style="max-width:760px">
<form method="POST" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
    @csrf @if($user->exists) @method('PUT') @endif
    <div class="form-grid">
        <div class="field"><label for="u_name">Full name</label><input id="u_name" type="text" name="name" value="{{ old('name', $user->name) }}" required placeholder="e.g. Brian Okello"></div>
        <div class="field"><label for="u_email">E-mail</label><input id="u_email" type="email" name="email" value="{{ old('email', $user->email) }}" required></div>
        <div class="field"><label for="u_phone">Phone</label><input id="u_phone" type="text" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="e.g. +256 700 000000"></div>
        <div class="field"><label for="u_role">Role</label><select id="u_role" name="role" required data-user-role>
            @foreach(\App\Enums\Role::cases() as $r)<option value="{{ $r->value }}" @selected(old('role', $user->role?->value) === $r->value)>{{ $r->label() }}</option>@endforeach
        </select></div>
        @if($customRoles->isNotEmpty())
        <div class="field"><label for="u_custom_role">Custom role name (optional)</label><select id="u_custom_role" name="custom_role_id"><option value="">Use standard role name</option>
            @foreach($customRoles as $customRole)<option value="{{ $customRole->id }}" data-profile="{{ $customRole->permission_profile }}" @selected((string) old('custom_role_id', $user->custom_role_id) === (string) $customRole->id)>{{ $customRole->name }} — {{ \App\Enums\Role::from($customRole->permission_profile)->label() }} profile</option>@endforeach
        </select><div class="hint">Custom roles use one existing permission profile; they do not create new permissions.</div>@error('custom_role_id')<div class="err">{{ $message }}</div>@enderror</div>
        @endif
        <div class="field"><label for="u_password">{{ $user->exists ? 'New temporary password (optional)' : 'Temporary password (optional)' }}</label><input id="u_password" type="password" name="password" autocomplete="new-password" placeholder="Leave blank to generate one">
            <div class="hint">Leave blank and a strong one is generated. At least 8 characters with letters and numbers if you type one. It is e-mailed to the user, who must change it at next sign-in.</div>
            @if($user->exists)<label class="check" style="margin-top:.4rem"><input type="checkbox" name="reset_password" value="1" @checked(old('reset_password'))> Reset password: generate a new temporary one and e-mail it</label>@endif</div>
        <div class="field"><label>&nbsp;</label><label class="check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> Account active</label></div>
    </div>

    <fieldset class="field project-picker" data-modal-wide>
        <legend><i class="fas fa-diagram-project"></i> Projects</legend>
        <p class="hint" style="margin-top:0" data-role-hint>
            <strong>Staff</strong> and <strong>Project Managers</strong> only see, and can only request materials for, the projects ticked here.
            <strong>Storekeepers</strong> only see and issue to the projects ticked here (plus the project of any site store they run).
            Other roles see every project; ticking a project adds them to its team list.
        </p>
        @if($projects->isEmpty())
            <p class="muted">No open projects yet. Create projects first under <a href="{{ route('projects.index') }}">Projects</a>, then assign people here.</p>
        @else
            @php($ticked = collect(old('project_ids', $assigned))->map(fn ($id) => (int) $id))
            <div class="picker-tools">
                <div class="input-icon"><i class="fas fa-magnifying-glass"></i><input type="text" placeholder="Find a project" data-picker-filter aria-label="Find a project"></div>
                <span class="muted"><strong data-picker-count>{{ $ticked->count() }}</strong> selected</span>
            </div>
            <div class="picker-list" data-picker>
                @foreach($projects as $p)
                    <label class="picker-item" data-picker-text="{{ strtolower($p->code.' '.$p->name) }}">
                        <input type="checkbox" name="project_ids[]" value="{{ $p->id }}" @checked($ticked->contains($p->id))>
                        <span><strong>{{ $p->code }}</strong> {{ $p->name }}
                            <small class="muted">· {{ str_replace('_', ' ', $p->status) }}@if($p->manager) · PM {{ $p->manager->name }}@endif</small></span>
                    </label>
                @endforeach
            </div>
        @endif
        @error('project_ids')<div class="err">{{ $message }}</div>@enderror
    </fieldset>

    <button class="btn">Save</button> <a class="btn secondary" href="{{ route('users.index') }}">Cancel</a>
</form>
@if($user->exists && $user->hasTwoFactor() && $user->id !== auth()->id())
    <form method="POST" action="{{ route('users.two-factor.reset', $user) }}" class="card" style="margin-top:1rem">
        @csrf @method('DELETE')
        <h3><i class="fas fa-shield-halved"></i> Two-step sign-in is on</h3>
        <p class="muted">If {{ $user->name }} lost the phone with the authenticator app, reset it. They will set it up again at their next sign-in (if their role requires it) and are signed out of the mobile app.</p>
        <button class="btn danger small" data-confirm="Reset two-step sign-in for {{ $user->name }}?">Reset two-step sign-in</button>
    </form>
@endif
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const profile = document.getElementById('u_role'), custom = document.getElementById('u_custom_role');
    if (!profile || !custom) return;
    const sync = () => {
        for (const option of custom.options) {
            if (!option.value) continue;
            option.hidden = option.dataset.profile !== profile.value;
            if (option.selected && option.hidden) custom.value = '';
        }
    };
    profile.addEventListener('change', sync); sync();
});
</script>
@endsection
