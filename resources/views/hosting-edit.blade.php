<!doctype html><meta charset="utf-8"><title>Edit file</title>
@include('nav')
<main><h2>{{ $dir }}/{{ $file }}</h2>
<form method="post" action="/hosting/{{ $h->id }}/file" onsubmit="return confirm('Save to the live website?')">@csrf
<input type="hidden" name="dir" value="{{ $dir }}"><input type="hidden" name="file" value="{{ $file }}">
<textarea name="text" spellcheck="false" style="width:100%;height:65vh;font-family:monospace">{{ "\n".$text }}</textarea>
<button>Save</button> <a href="/hosting/{{ $h->id }}?dir={{ urlencode($dir) }}">Cancel</a></form></main>
