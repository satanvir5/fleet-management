<style>:root{color-scheme:light dark}body{margin:0;padding:52px 0 0 210px;font:14px/1.5 system-ui}
.top{position:fixed;inset:0 0 auto 0;height:52px;background:#131c2b;color:#fff;display:flex;align-items:center;justify-content:space-between;padding:0 18px;z-index:2}
.side{position:fixed;top:52px;bottom:0;left:0;width:210px;overflow:auto;background:#1b2739;box-sizing:border-box;padding:10px}.side a{display:block;color:#fff;text-decoration:none;padding:7px 10px;border-radius:6px}.side a:hover{background:#2f6bed}
@media(max-width:700px){body{padding-left:0}.side{position:static;width:auto;margin-top:0}}</style>
<div class="top"><b>Fleet Control</b><form method="post" action="/logout">@csrf {{ auth()->user()->username }} <button>Log out</button></form></div>
<div class="side"><a href="/">Dashboard</a>
@if(auth()->user()->role === 'admin')<a href="/servers/new">Add server</a><a href="/hosting">Shared hosting</a><a href="/users">Users and access</a><a href="/security">Security and approvals</a>@endif
<hr>@foreach(\App\Services\Access::servers() as $n)<a href="/servers/{{ $n->id }}">{{ $n->name }}</a>@if(auth()->user()->role === 'admin')<small>@foreach(['deploy','terminal','database'] as $k)<a href="/servers/{{ $n->id }}/{{ $k }}">{{ $k }}</a>@endforeach</small>@endif @endforeach</div>
<style>main{padding:20px;max-width:1150px;margin:auto}input,select,button{font:inherit;padding:6px 10px;border:1px solid #8886;border-radius:6px}button{cursor:pointer}
.box{border:1px solid #8885;border-radius:10px;padding:14px;margin:10px 0;overflow:auto}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px}
table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:8px;border-bottom:1px solid #8884;vertical-align:top}.side small a{display:inline-block;padding:2px 6px;opacity:.8}</style>
