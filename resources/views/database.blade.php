<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Databases</title>
@include('nav')
<main><h1>{{ $server->name }}: databases</h1>
@if(session('msg'))<p class="box">{{ session('msg') }}</p>@endif @if($errors->any())<p class="box">{{ $errors->first() }}</p>@endif @if($error)<p class="box">{{ $error }}</p>@endif
<form method="post" action="/servers/{{ $server->id }}/action" onsubmit="return confirm('This affects every application using MySQL. Continue?')">@csrf<input type="hidden" name="kind" value="systemd"><input type="hidden" name="target" value="mysql">
<b>MySQL server:</b> <button name="do" value="start">Start</button> <button name="do" value="stop">Stop</button> <button name="do" value="restart">Restart</button></form>
<p><input id="q" placeholder="Search database…"> <button onclick="nw.showModal()">+ New database</button></p>
<table><thead><tr><th>Database</th><th>Size (MB)</th><th>Tables</th><th>Actions</th></tr></thead><tbody>
@foreach($dbs as $d)<tr><td><b>{{ $d[1] }}</b></td><td>{{ $d[2] }}</td><td>{{ $d[3] ?? 0 }}</td><td><form method="post" action="/servers/{{ $server->id }}/database">@csrf<input type="hidden" name="db" value="{{ $d[1] }}"><input type="hidden" name="confirm">
<button name="do" value="lock" onclick="return confirm('Block this database for its users?')">Down</button> <button name="do" value="unlock">Up</button> <button name="do" value="backup">Backup</button> <button name="do" value="drop" style="color:#c73643" onclick="this.form.confirm.value=prompt('This deletes all data. Type the database name:')||''">Drop</button></form></td></tr>@endforeach
</tbody></table>
<details><summary>Database users ({{ $users->count() }})</summary>@foreach($users as $u)<div>{{ $u[1] }}@ {{ $u[2] }}</div>@endforeach</details></main>
<dialog id="nw"><h3>New database and user</h3><form method="post" action="/servers/{{ $server->id }}/database">@csrf
<p><input name="db" placeholder="Name" required></p><p><input type="password" name="password" placeholder="Password (12+)" minlength="12" required></p>
<button name="do" value="create">Create</button> <button type="button" onclick="nw.close()">Cancel</button></form></dialog>
<script>document.getElementById('q').oninput=e=>document.querySelectorAll('tbody tr').forEach(r=>r.hidden=!r.cells[0].textContent.toLowerCase().includes(e.target.value.toLowerCase()))</script>
