<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Shared hosting</title>
@include('nav')
<main><h1>Shared hosting</h1>
@if(session('msg'))<p class="box">{{ session('msg') }}</p>@endif @if($errors->any())<p class="box">{{ $errors->first() }}</p>@endif
<p>@foreach($list as $x)<a href="/hosting/{{ $x->id }}"><button>{{ $x->name }}</button></a> @endforeach</p>
<details @if($list->isEmpty()) open @endif><summary>Add cPanel account</summary><form method="post" action="/hosting" class="box grid">@csrf
<input name="name" placeholder="Name" required><input name="host" placeholder="cPanel host, e.g. example.com" required><input name="username" placeholder="cPanel username" required><input type="password" name="token" placeholder="API token" required><button>Save</button></form></details>
@if($h)
  <h2>{{ $h->name }}</h2>@if($error)<p class="box">{{ $error }}</p>@endif
  @if($quota)<p>Disk used: {{ $quota['megabytes_used'] ?? '?' }} MB of {{ ($quota['megabyte_limit'] ?? 0) ?: 'unlimited' }}</p>@endif
  <h3>Websites</h3><table>@foreach($names as $n)@php $res = $status[$n] ?? null; $up = $res instanceof \Illuminate\Http\Client\Response && $res->successful(); @endphp
  <tr><td><a href="https://{{ $n }}" target="_blank" rel="noopener noreferrer">{{ $n }} ↗</a></td><td style="color:{{ $up ? '#17824d' : '#c73643' }}">{{ $up ? 'Live' : ($res instanceof \Illuminate\Http\Client\Response ? 'Error '.$res->status() : 'No answer') }}</td></tr>@endforeach</table>
  <h3>Databases</h3><table>@foreach($dbs as $d)<tr><td>{{ $d['database'] }}</td><td>{{ implode(', ', $d['users'] ?? []) }}</td><td>{{ round(($d['disk_usage'] ?? 0) / 1048576, 1) }} MB</td></tr>@endforeach</table>
  <form method="post" action="/hosting/{{ $h->id }}/database" class="box">@csrf {{ $h->username }}_<input name="db" placeholder="name" required> <input type="password" name="password" placeholder="Password (12+)" required> <button>Create database and user</button></form>
  <h3>Files: {{ $dir }}</h3>@if($dir !== 'public_html')<a href="?dir={{ urlencode(dirname($dir)) }}">⬆ Up</a>@endif
  <table>@foreach($files as $f)<tr><td>@if($f['type'] === 'dir')📁 <a href="?dir={{ urlencode($dir.'/'.$f['file']) }}">{{ $f['file'] }}</a>@else 📄 <a href="/hosting/{{ $h->id }}/file?{{ http_build_query(['dir' => $dir, 'file' => $f['file']]) }}">{{ $f['file'] }}</a>@endif</td></tr>@endforeach</table>
  <form method="post" action="/hosting/{{ $h->id }}" onsubmit="return confirm('Remove from Fleet Control?')">@csrf @method('delete')<button>Remove account</button></form>
@endif</main>
