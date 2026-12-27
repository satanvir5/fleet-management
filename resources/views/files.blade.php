<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Files</title>
@include('nav')
<main>
<a href="/servers/{{ $server->id }}">← {{ $server->name }}</a><h2>{{ $dir }}</h2>
@php $url = fn ($k, $v) => "/servers/{$server->id}/apps/config?" . http_build_query(['path' => $path, $k => $v]); @endphp
@if($dir !== $path)<div><a href="{{ $url('dir', dirname($dir)) }}">⬆ Up</a></div>@endif
@foreach($entries as [$name, $isDir])<div>{{ $isDir ? '📁' : '📄' }} <a href="{{ $url($isDir ? 'dir' : 'file', "$dir/$name") }}">{{ $name }}</a></div>@endforeach
</main>
