<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $tool }}</title>
@include('nav')
<main><h1>{{ $server->name }}: {{ $tool }}</h1>
@if(session('msg'))<p class="box">{{ session('msg') }}</p>@endif
@if($errors->any())<p class="box">{{ $errors->first() }}</p>@endif
@if($tool === 'terminal')
<form method="post" action="/servers/{{ $server->id }}/terminal" class="box">@csrf<input name="dir" value="{{ $dir ?? '/var/www' }}" size="30"> <input name="command" placeholder="Command (runs as root)" size="60" autofocus required> <button>Run</button></form>
@elseif($tool === 'deploy')
<form method="post" action="/servers/{{ $server->id }}/deploy" enctype="multipart/form-data" class="box grid">@csrf
<label>ZIP file <input type="file" name="zip" accept=".zip" required></label><label>Project name <input name="name" required></label>
<label>Type <select name="type"><option value="php">PHP / Laravel</option><option value="static">Static HTML</option><option value="proxy">Node, Python or Java</option></select></label>
<label>Domain (or server IP) <input name="domain" required></label><label>Web port <input name="port" type="number" value="80"></label>
<label>App port (Node/Python/Java) <input name="app_port" type="number"></label><label>Start command <input name="start" placeholder="npm start"></label>
<label>Email for SSL (blank = no SSL) <input name="email" type="email"></label><button onclick="return confirm('Deploy to the live server?')">Deploy</button></form>
@else
<form method="post" action="/servers/{{ $server->id }}/database" class="box">@csrf<input name="db" placeholder="Database name" required> <input type="password" name="password" placeholder="New user password (12+)"> <input name="confirm" placeholder="Retype name to drop">
<button name="do" value="create">Create with user</button> <button name="do" value="backup">Download backup</button> <button name="do" value="drop">Drop</button></form>
@endif
@if($out !== null)<pre class="box">{{ $out }}</pre>@endif</main>
