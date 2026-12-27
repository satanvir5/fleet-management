@foreach($acts as $a)<form method="post" action="/servers/{{ $server->id }}/action" onsubmit="return confirm('Run this action?')">@csrf
<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="target" value="{{ $target }}"><button name="do" value="{{ $a }}">{{ $a }}</button></form>@endforeach
