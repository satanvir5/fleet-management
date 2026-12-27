<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="refresh" content="30"><title>Dashboard</title>
@include('nav')
<style>.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px}.sv{border:1px solid #8885;border-top:5px solid #17824d;border-radius:10px;padding:14px}.sv.bad{border-top-color:#c73643}
.sv h3{margin:0}.line{display:flex;justify-content:space-between;border-bottom:1px solid #8883;padding:3px 0}.red{color:#c73643}.tabs button.on{background:#2f6bed;color:#fff}</style>
<main><h1>Dashboard</h1>
<p class="tabs"><button data-t="bad">Offline / problems ({{ $cards->where('bad', true)->count() }})</button> <button data-t="ok">Live ({{ $cards->where('bad', false)->count() }})</button> <input id="q" placeholder="Search server or service…"></p>
<div class="cards">@foreach($cards as $c)<div class="sv {{ $c->bad ? 'bad' : '' }}" data-g="{{ $c->bad ? 'bad' : 'ok' }}">
<h3><a href="/servers/{{ $c->s->id }}">{{ $c->s->name }}</a></h3><small>{{ $c->s->host }} · {{ $c->offline ? 'SERVER UNREACHABLE' : ($c->at ? 'checked '.$c->at : 'not checked yet') }}</small>
<p><b class="red">{{ $c->down->count() }} down</b> · {{ $c->up->count() }} running</p>
@foreach($c->down as $k => $v)<div class="line red"><span>{{ $k }}</span><b>{{ $v }}</b></div>@endforeach
<details><summary>Running items</summary>@foreach($c->up as $k => $v)<div class="line"><span>{{ $k }}</span><span>{{ $v }}</span></div>@endforeach</details>
@if(auth()->user()->role === 'admin')<form method="post" action="/servers/{{ $c->s->id }}" onsubmit="return confirm('Remove this server?')">@csrf @method('delete')<button>Remove server</button></form>@endif
</div>@endforeach</div>
<p id="none" hidden>No servers in this tab.</p>
<h2>Recent changes</h2><table>@foreach($events as $e)<tr><td><small>{{ $e->created_at }}</small></td><td>{{ $servers->firstWhere('id', $e->server_id)?->name }}</td><td>{{ \Illuminate\Support\Facades\Crypt::decryptString($e->message) }}</td></tr>@endforeach</table>
<button onclick="Notification.requestPermission()">Allow desktop notifications</button></main>
<script>
const q=document.getElementById('q'),tabs=[...document.querySelectorAll('[data-t]')];let tab=sessionStorage.dash||'bad';
function show(){let n=0;document.querySelectorAll('.sv').forEach(c=>{c.hidden=c.dataset.g!==tab||!c.textContent.toLowerCase().includes(q.value.toLowerCase());if(!c.hidden)n++});
tabs.forEach(b=>b.classList.toggle('on',b.dataset.t===tab));document.getElementById('none').hidden=n>0}
tabs.forEach(b=>b.onclick=()=>{tab=sessionStorage.dash=b.dataset.t;show()});q.oninput=show;show();
const last={{ (int) $events->max('id') }};
if(+localStorage.seen&&last>+localStorage.seen&&window.Notification&&Notification.permission==='granted')new Notification('Fleet Control: new server changes');
localStorage.seen=last;
</script>
