<!doctype html><meta charset="utf-8"><title>Edit config</title>
@include('nav')
<main>
<h2>{{ $file }}</h2>
<form method="post" action="/servers/{{ $server->id }}/apps/config" onsubmit="return confirm('Save to the live server?')">@csrf
<input type="hidden" name="path" value="{{ $path }}"><input type="hidden" name="file" value="{{ $file }}"><input type="hidden" name="hash" value="{{ $hash }}">
<textarea name="text" spellcheck="false" style="width:100%;height:70vh;font-family:monospace">{{ "\n".$text }}</textarea>
<button>Save</button> <a href="/servers/{{ $server->id }}/apps">Cancel</a></form>
</main>
