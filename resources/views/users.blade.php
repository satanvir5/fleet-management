<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Users</title>
@include('nav')
<style>.head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}.primary{background:#2f6bed;color:#fff;border-color:#2f6bed}
.tag{padding:2px 10px;border-radius:20px;font-size:12px;color:#fff;background:#17824d}.tag.off{background:#c73643}
dialog{border:1px solid #8886;border-radius:12px;padding:20px;width:min(440px,92vw)}dialog::backdrop{background:#0008}dialog label{display:block;margin:8px 0}dialog input:not([type=checkbox]),dialog select{width:100%;box-sizing:border-box}</style>
<main>
<div class="head"><h1>Users</h1><span><input id="q" placeholder="Search users…"> <button class="primary" onclick="add.showModal()">+ New user</button></span></div>
@if(session('msg'))<p class="box">{{ session('msg') }}</p>@endif
@if($errors->any())<p class="box" style="border-color:#c73643">Not saved: {{ implode(' ', $errors->all()) }}</p>@endif
<table><thead><tr><th>User</th><th>Role</th><th>Status</th><th>Access</th><th>Actions</th></tr></thead><tbody>
@foreach($users as $u)<tr><td><b>{{ $u->username }}</b></td><td>{{ $u->role }}</td><td><span class="tag {{ $u->is_active ? '' : 'off' }}">{{ $u->is_active ? 'Active' : 'Inactive' }}</span></td>
<td>@if($u->role === 'admin') Everything @else
@forelse($access[$u->id] ?? [] as $a)<div>{{ $servers->firstWhere('id', $a->server_id)?->name }} · {{ $a->path ?? 'whole server' }} · {{ $a->perms }}
<form method="post" action="/access/{{ $a->id }}" style="display:inline" onsubmit="return confirm('Remove this access?')">@csrf @method('delete')<button title="Remove">×</button></form></div>@empty No access yet @endforelse @endif</td>
<td><button onclick="document.getElementById('e{{ $u->id }}').showModal()">Edit</button>
@if($u->role === 'user')<button onclick="document.getElementById('a{{ $u->id }}').showModal()">Add access</button>@endif

<dialog id="e{{ $u->id }}"><h3>Edit {{ $u->username }}</h3><form method="post" action="/users/{{ $u->id }}">@csrf
<label>Username <input name="username" value="{{ $u->username }}" required></label>
<label>Role <select name="role"><option @selected($u->role === 'user')>user</option><option @selected($u->role === 'admin')>admin</option></select></label>
<label>Status <select name="is_active"><option value="1">Active</option><option value="0" @selected(!$u->is_active)>Inactive</option></select></label>
<label><input type="checkbox" name="need_approval" value="1" @checked($u->need_approval)> Admin must approve each login</label>
<label>New password (blank = keep) <input type="password" name="password" minlength="10" autocomplete="new-password"></label>
<button class="primary">Save changes</button> <button type="button" onclick="this.closest('dialog').close()">Cancel</button></form></dialog>

<dialog id="a{{ $u->id }}"><h3>Access for {{ $u->username }}</h3><form method="post" action="/users/{{ $u->id }}/access">@csrf
<label>Server <select name="server_id">@foreach($servers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></label>
<label>Application path (blank = whole server) <input name="path" placeholder="/var/www/shop"></label>
@foreach(['view' => 'See server', 'services' => 'Services, cron, ports', 'db' => 'Databases', 'apps' => 'Applications up/down', 'config' => 'Files and config'] as $p => $label)
<label><input type="checkbox" name="perms[]" value="{{ $p }}"> {{ $label }}</label>@endforeach
<button class="primary">Give access</button> <button type="button" onclick="this.closest('dialog').close()">Cancel</button></form></dialog></td></tr>@endforeach
</tbody></table></main>
<dialog id="add"><h3>New user</h3><form method="post" action="/users">@csrf
<label>Username (letters, numbers, - or _) <input name="username" value="{{ old('username') }}" required></label>
<label>Password (10 characters or more) <input type="password" name="password" minlength="10" autocomplete="new-password" required></label>
<label>Role <select name="role"><option>user</option><option>admin</option></select></label>
<label><input type="checkbox" name="need_approval" value="1"> Admin must approve each login</label>
<button class="primary">Create user</button> <button type="button" onclick="add.close()">Cancel</button></form></dialog>
<script>
const add=document.getElementById('add');
document.getElementById('q').oninput=e=>document.querySelectorAll('tbody tr').forEach(r=>r.hidden=!r.cells[0].textContent.toLowerCase().includes(e.target.value.toLowerCase()));
</script>
