<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $server->name }}</title>
<style>
:root{color-scheme:light dark;--bg:light-dark(#eef1f5,#0f141b);--card:light-dark(#fff,#19202a);--line:light-dark(#dfe4ea,#2b3543);--a:#2f6bed}
body{margin:0;background:var(--bg);font:14px/1.5 system-ui}header{background:#131c2b;color:#fff;padding:12px 24px;display:flex;gap:18px;flex-wrap:wrap}header a{color:#fff;text-decoration:none}header a.on{border-bottom:2px solid var(--a)}
main{max-width:1150px;margin:auto;padding:20px}nav button{border:0;background:none;padding:8px 14px;border-bottom:3px solid transparent}nav button.on{border-color:var(--a);font-weight:700}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:14px;margin-top:14px}.card{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:14px;overflow-wrap:anywhere}
.pill{border-radius:20px;padding:1px 10px;font-size:12px;color:#fff;background:#c73643}.pill.ok{background:#17824d}
input,button,a.btn{font:inherit;padding:5px 10px;border:1px solid var(--line);border-radius:6px;cursor:pointer}form{display:inline}
table{width:100%;border-collapse:collapse;background:var(--card);border:1px solid var(--line)}
th,td{text-align:left;padding:7px 10px;border-bottom:1px solid var(--line);vertical-align:middle;overflow-wrap:anywhere}th{cursor:pointer;font-size:13px}
tbody tr:hover{background:#2f6bed14}td:last-child{white-space:nowrap;text-align:right}.wrap{overflow-x:auto;margin-top:12px}
.pill{white-space:nowrap;display:inline-block}td .pill{margin:1px 0}.chip{display:inline-block;border:1px solid var(--line);border-radius:6px;padding:1px 8px;margin:2px}td form{display:inline-block}
</style>
@include('nav')
<main>
<h1>{{ $server->name }} <span class="pill {{ $error ? '' : 'ok' }}">{{ $error ? 'offline' : 'online' }}</span></h1>
@if(auth()->user()->role === 'admin')<form method="post" action="/servers/{{ $server->id }}" onsubmit="return confirm('Remove this server from Fleet Control?')">@csrf @method('delete')<button style="color:#c73643">Remove server</button></form>@endif
@if(auth()->user()->role === 'admin')<form method="post" action="/servers/{{ $server->id }}/power" onsubmit="this.confirm.value=prompt('Type the server name to confirm:')||'';return this.confirm.value!==''">@csrf<input type="hidden" name="confirm">
<button name="do" value="offline">Take websites offline</button> <button name="do" value="online">Bring online</button> <button name="do" value="reboot">Restart server</button></form>@endif
@if(session('msg'))<p class="card">{{ session('msg') }}</p>@endif
@if($error)<p class="card">{{ $error }}</p>@endif
@if(auth()->user()->role === 'admin')<details><summary>Connection settings</summary><form method="post" action="/servers/{{ $server->id }}/settings">@csrf SSH port <input name="port" type="number" value="{{ $server->port }}"> <input type="password" name="sudo_password" placeholder="Sudo password (blank = keep)"> <button>Save</button></form></details>@endif
@php
  $pill = fn ($state) => in_array($state, ['active','running','RUNNING','enabled','listening']) ? 'ok' : '';
  $known = [22=>'SSH',25=>'Mail',53=>'DNS',80=>'HTTP',443=>'HTTPS',3000=>'Node',3306=>'MySQL',5432=>'PostgreSQL',6379=>'Redis',27017=>'MongoDB',33060=>'MySQL X'];
@endphp
<nav><button data-t="apps">Applications ({{ count($apps) }})</button><button data-t="db">Databases ({{ count($dbservers) }})</button><button data-t="svc">Services ({{ count($services) }})</button><button data-t="cron">Cron ({{ count($cron) }})</button><button data-t="port">Ports ({{ count($ports) }})</button></nav>
<p><input id="q" placeholder="Search this tab…" size="34">
<select id="st" style="padding:6px"><option value="">All status</option><option value="1">Running / enabled</option><option value="0">Stopped / down</option></select>
<a class="btn" href="">Rescan</a> <small id="n"></small></p>

<div class="wrap" id="apps">@if(auth()->user()->role === 'admin')<form method="post" action="/servers/{{ $server->id }}/apps" style="margin-bottom:8px">@csrf<input name="path" placeholder="/var/www/my-project" size="36" required> <button>Add project folder</button></form>@endif<table><thead><tr><th>Application</th><th>Type</th><th>Status</th><th>Database</th><th>Services</th><th>Actions</th></tr></thead><tbody>
@foreach($apps as $a)<tr data-up="{{ $a['down'] ? 0 : 1 }}"><td><b>{{ basename($a['path']) }}</b><br><small>{{ $a['path'] }}</small></td><td>{{ $a['kind'] }}</td>
<td><span class="pill {{ $a['down'] ? '' : 'ok' }}">{{ $a['down'] ? 'down' : 'enabled' }}</span></td>
<td>@forelse($a['dbs'] as $d)<span class="pill {{ $d['up'] ? 'ok' : '' }}">{{ $d['at'] }}</span> @empty - @endforelse</td>
<td><small>@forelse($a['services'] as $v){{ $v[1] }}: {{ $v[2] }}<br>@empty - @endforelse</small></td>
<td><form method="post" action="/servers/{{ $server->id }}/apps/power" onsubmit="return confirm('Change this live application?')">@csrf<input type="hidden" name="path" value="{{ $a['path'] }}"><button name="up" value="1">Enable</button> <button name="up" value="0">Take down</button></form>
@php
  $link = $links[$a['path']] ?? null;
  if (!$link && $a['urls']) { [$name, $port, $ssl] = $a['urls'][0];
    $link = ($ssl ? 'https://' : 'http://') . (in_array($name, ['', '_', 'localhost']) ? $server->host : $name) . (in_array($port, [80, 443]) ? '' : ":$port"); }
@endphp
@if($link)<a class="btn" href="{{ $link }}" target="_blank" rel="noopener noreferrer">Open ↗</a>@endif
<form method="post" action="/servers/{{ $server->id }}/apps">@csrf<input type="hidden" name="path" value="{{ $a['path'] }}"><input type="hidden" name="url"><button type="button" onclick="const u=prompt('Application link',@js($link ?? 'http://'));if(u!==null){this.form.url.value=u;this.form.submit()}">{{ $link ? 'Edit link' : 'Set link' }}</button></form>
<a class="btn" href="/servers/{{ $server->id }}/apps/config?{{ http_build_query(['path' => $a['path']]) }}">Files</a></td></tr>@endforeach
</tbody></table></div>

<div class="wrap" id="db"><table><thead><tr><th>Server</th><th>Status</th><th>Databases</th><th>Open connections</th><th>Actions</th></tr></thead><tbody>
@foreach($dbservers as $d)<tr data-up="{{ $d['state'] === 'active' ? 1 : 0 }}"><td><b>{{ $d['name'] }}</b></td><td><span class="pill {{ $pill($d['state']) }}">{{ $d['state'] }}</span></td>
<td>@forelse($d['databases'] as $n)<span class="chip">{{ $n }}</span>@empty - @endforelse</td><td><small>@forelse($d['connections'] as $c){{ $c }}<br>@empty {{ in_array($d['name'], ['mysql','mariadb']) ? 'None open right now' : 'Not shown for this type' }} @endforelse</small></td>
<td>@include('act', ['kind' => 'systemd', 'target' => $d['name'], 'acts' => ['start','stop','restart']])</td></tr>@endforeach
</tbody></table></div>

<div class="wrap" id="svc"><table><thead><tr><th>Service</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($services as $v)<tr data-up="{{ $v['state'] === 'active' ? 1 : 0 }}"><td>{{ $v['name'] }}</td><td><span class="pill {{ $pill($v['state']) }}">{{ $v['state'] }}</span></td>
<td>@include('act', ['kind' => 'systemd', 'target' => $v['name'], 'acts' => ['start','stop','restart']])</td></tr>@endforeach
</tbody></table></div>

<div class="wrap" id="cron"><table><thead><tr><th>Cron job</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($cron as $c)<tr data-up="{{ $c['state'] === 'enabled' ? 1 : 0 }}"><td>{{ $c['name'] }}</td><td><span class="pill {{ $pill($c['state']) }}">{{ $c['state'] }}</span></td>
<td>@include('act', ['kind' => 'cron', 'target' => $c['name'], 'acts' => ['enable','disable']])</td></tr>@endforeach
</tbody></table></div>

<div class="wrap" id="port"><table><thead><tr><th>Port</th><th>Usually used by</th><th>Actions</th></tr></thead><tbody>
@foreach($ports as $p)<tr data-up="1"><td><b>{{ $p }}</b></td><td>{{ $known[$p] ?? '-' }}</td>
<td>@include('act', ['kind' => 'port', 'target' => $p, 'acts' => ['block','unblock']])</td></tr>@endforeach
</tbody></table></div>
</main>
<script>
const tabs=[...document.querySelectorAll('nav button')],q=document.getElementById('q'),st=document.getElementById('st');
let tab=sessionStorage.tab||'apps';
function filter(){
  const rows=[...document.querySelectorAll('#'+tab+' tbody tr')];let n=0;
  for(const r of rows){r.hidden=!r.textContent.toLowerCase().includes(q.value.toLowerCase())||(st.value&&r.dataset.up!==st.value);if(!r.hidden)n++}
  document.getElementById('n').textContent=n+' of '+rows.length+' shown';
}
function show(t){tab=sessionStorage.tab=t;tabs.forEach(b=>{b.classList.toggle('on',b.dataset.t===t);document.getElementById(b.dataset.t).hidden=b.dataset.t!==t});filter()}
tabs.forEach(b=>b.onclick=()=>show(b.dataset.t));q.oninput=st.onchange=filter;
document.querySelectorAll('th').forEach(h=>h.onclick=()=>{
  const body=h.closest('table').tBodies[0],i=h.cellIndex,d=h.dataset.d=h.dataset.d==='1'?-1:1;
  body.append(...[...body.rows].sort((a,b)=>d*a.cells[i].textContent.trim().localeCompare(b.cells[i].textContent.trim(),undefined,{numeric:true})));
});
show(tabs.some(b=>b.dataset.t===tab)?tab:'apps');
</script>
