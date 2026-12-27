<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login</title>
<body style="font:15px system-ui;max-width:300px;margin:15vh auto;color-scheme:light dark"><h1>Fleet Control</h1>
<p>{{ session('msg') }}</p><form method="post" action="/login">@csrf
<p><input name="username" placeholder="Username" required style="width:100%;padding:8px"></p>
<p><input type="password" name="password" placeholder="Password" required style="width:100%;padding:8px"></p>
<p><input name="code" placeholder="2-step code (if enabled)" style="width:100%;padding:8px"></p>
<button style="padding:8px 16px">Log in</button></form>
