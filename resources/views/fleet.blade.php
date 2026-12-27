<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Add server</title>
@include('nav')
<main><h1>Add server</h1>@if($errors->any())<p class="box">{{ $errors->first() }}</p>@endif
<form method="post" action="/servers" class="box grid" enctype="multipart/form-data">@csrf<input name="name" placeholder="Name" required><input name="host" placeholder="IP address" required><input name="user" placeholder="SSH user" required><input name="port" type="number" value="22" required>
<label>SSH key file (.pem) <input type="file" name="key_file"></label><input type="password" name="password" placeholder="SSH password"><input type="password" name="sudo_password" placeholder="Sudo password (if needed)"><button>Save server</button></form></main>
