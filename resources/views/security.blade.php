<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Security</title>
@include('nav')
<main style="padding:20px"><p>{{ session('msg') }}</p>
<h2>Login requests</h2>
@forelse($requests as $q)<form method="post" action="/security">@csrf<input type="hidden" name="request" value="{{ $q->id }}">{{ $q->username }} from {{ $q->ip }} <button name="decision" value="yes">Approve</button> <button name="decision" value="no">Reject</button></form>@empty<p>None waiting. Reload to check.</p>@endforelse
<p>Turn approval on or off for each user on the <a href="/users">Users page</a>.</p>
<h2>Your two-step login</h2>
@if(auth()->user()->totp_secret)<p>Enabled.</p>@else<div id="qr" style="background:#fff;padding:12px;display:inline-block"></div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>new QRCode('qr',{text:'otpauth://totp/FleetControl:'+encodeURIComponent(@js(auth()->user()->username))+'?secret={{ session('new_secret') }}&issuer=FleetControl',width:200,height:200});</script>
<p>Scan the code with Google Authenticator. Or in Google Authenticator choose "Enter a setup key" and type: <code>{{ session('new_secret') }}</code></p>
<form method="post" action="/security">@csrf<input name="code" placeholder="6-digit code" required> <button>Enable</button></form>@endif
</main>
