<?php
namespace App\Http\Controllers;

use App\Services\Remote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};

class ToolsController extends Controller
{
    private function server($id) {
        abort_unless(Auth::user()->totp_secret, 403, 'Enable two-step login first (Security page).');
        set_time_limit(0);
        return \App\Models\Server::query()->find($id) ?? abort(404);
    }
    private function sh($s, string $script): string {
        $r = Remote::run($s, $script);
        return trim(str_replace('__OK__', '', $r->output()) . "\n" . ($r->successful() ? '' : $r->errorOutput()));
    }
    private function page($s, string $tool, ?string $out = null, array $extra = []) {
        return view('tools', ['server' => $s, 'tool' => $tool, 'out' => $out] + $extra);
    }

    public function show($id, $tool) {
        $s = $this->server($id);
        if ($tool === 'terminal') {
            return view('terminal', ['server' => $s]);
        }
        if ($tool === 'deploy') return $this->page($s, $tool);
        $raw = $this->sh($s, "mysql -N -e \"select 'D',s.schema_name,ifnull(round(sum(t.data_length+t.index_length)/1048576,1),0),count(t.table_name) from information_schema.schemata s left join information_schema.tables t on t.table_schema=s.schema_name group by s.schema_name union all select 'U',user,host,'' from mysql.user\" 2>&1");
        $rows = collect(explode("\n", $raw))->map(fn ($l) => explode("\t", trim($l)))->filter(fn ($p) => count($p) >= 3);
        return view('database', ['server' => $s, 'error' => $rows->isEmpty() ? $raw : null,
            'dbs' => $rows->filter(fn ($p) => $p[0] === 'D' && !in_array($p[1], ['mysql', 'sys', 'information_schema', 'performance_schema'])),
            'users' => $rows->filter(fn ($p) => $p[0] === 'U')]);
    }

    public function terminal(Request $r, $id) {
        $s = $this->server($id);
        $d = $r->validate(['command' => 'required|max:2000', 'dir' => ['required', "regex:#^/[^'\n]*$#"]]);
        if (preg_match('/^\s*(sudo\s+)?(nano|vim?|top|htop|less|more|watch|su|mysql\s*$|tail\s+.*-f)\b/', $d['command']))
            return response()->json(['out' => 'This command needs a live terminal. Use PuTTY for it, or the Files page to edit.', 'cwd' => $d['dir']]);
        $inner = base64_encode('eval "$(echo ' . base64_encode($d['command']) . ' | base64 -d)" 2>&1' . "\nprintf '\\n@@CWD@@%s' \"\$PWD\"");
        $out = $this->sh($s, "cd '{$d['dir']}' && nice timeout -k 5 45 bash -c \"\$(echo $inner | base64 -d)\" </dev/null 2>&1 | head -c 100000; true");
        $p = explode('@@CWD@@', $out);
        return response()->json(['out' => rtrim($p[0]), 'cwd' => isset($p[1]) ? trim($p[1]) : $d['dir']], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function deploy(Request $r, $id) {
        $s = $this->server($id);
        $d = $r->validate(['zip' => 'required|file|mimes:zip', 'name' => ['required', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'type' => 'required|in:php,static,proxy', 'domain' => ['required', 'regex:/^[a-z0-9.-]+$/i'],
            'port' => 'required|integer|between:1,65535', 'app_port' => 'nullable|integer|between:1024,65535',
            'start' => 'nullable|max:200', 'email' => 'nullable|email']);
        $n = $d['name']; $dir = "/var/www/$n"; $tmp = '/tmp/fleet-' . bin2hex(random_bytes(8)) . '.zip';
        if (!Remote::upload($s, $r->file('zip')->getRealPath(), $tmp)) return back()->with('msg', 'Upload failed. Open the server page once, then retry.');

        $root = $dir; $body = 'location / { try_files $uri $uri/ =404; }';
        if ($d['type'] === 'php') $body = 'index index.php index.html; location / { try_files $uri $uri/ /index.php?$query_string; } location ~ \.php$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:__SOCK__; } location ~ /\. { deny all; }';
        if ($d['type'] === 'proxy') $body = 'location / { proxy_pass http://127.0.0.1:' . (int) ($d['app_port'] ?? 3000) . '; proxy_set_header Host $host; proxy_set_header X-Forwarded-Proto $scheme; }';
        $conf = base64_encode("server { listen {$d['port']}; server_name {$d['domain']}; root __ROOT__; client_max_body_size 50m; $body }\n");

        $script = <<<SH
set -e
[ ! -e $dir ] && [ ! -e /etc/nginx/sites-available/$n ] || { echo 'A project with this name already exists'; rm $tmp; exit 0; }
mkdir -p $dir && unzip -q $tmp -d $dir && rm $tmp
if [ "\$(ls -A $dir | wc -l)" = 1 ] && [ -d $dir/* ]; then inner=\$(echo $dir/*); shopt -s dotglob; mv "\$inner"/* $dir/; rmdir "\$inner"; fi
chown -R www-data:www-data $dir
root=$dir; [ -d $dir/public ] && root=$dir/public
sock=\$(ls /run/php/php*-fpm.sock 2>/dev/null | head -1)
echo $conf | base64 -d | sed "s#__ROOT__#\$root#; s#__SOCK__#\$sock#" > /etc/nginx/sites-available/$n
ln -s /etc/nginx/sites-available/$n /etc/nginx/sites-enabled/$n
nginx -t 2>&1 || { rm /etc/nginx/sites-enabled/$n; echo 'Nginx config failed, site not enabled'; exit 0; }
systemctl reload nginx
ufw status | grep -q 'Status: active' && ufw allow {$d['port']}/tcp
echo "Deployed to $dir"

SH;
        if ($d['type'] === 'proxy' && !empty($d['start'])) {
            $unit = base64_encode("[Service]\nUser=www-data\nWorkingDirectory=$dir\nEnvironment=PORT=" . ($d['app_port'] ?? 3000)
                . "\nExecStart=/bin/bash -c '" . str_replace("'", '', $d['start']) . "'\nRestart=always\n[Install]\nWantedBy=multi-user.target\n");
            $script .= "echo $unit | base64 -d > /etc/systemd/system/$n.service\nsystemctl daemon-reload\nsystemctl enable --now $n 2>&1\n";
        }
        if (!empty($d['email'])) $script .= "certbot --nginx -d {$d['domain']} -m {$d['email']} --agree-tos --non-interactive --redirect 2>&1 || echo 'SSL failed: check DNS, port 80 and certbot'\n";
        return $this->page($s, 'deploy', $this->sh($s, $script));
    }

    public function power(Request $r, $id) {
        $s = \App\Models\Server::query()->find($id) ?? abort(404);
        $do = $r->validate(['do' => 'required|in:reboot,offline,online'])['do'];
        if ($r->input('confirm') !== $s->name) return back()->with('msg', 'Server name did not match. Nothing done.');
        $loop = fn ($verb) => "for s in nginx apache2 supervisor; do systemctl $verb \$s 2>/dev/null && echo \"\$s $verb ok\"; done; true";
        $cmd = ['reboot' => 'shutdown -r +1 2>&1', 'offline' => $loop('stop'), 'online' => $loop('start')][$do];
        return back()->with('msg', $this->sh($s, $cmd));
    }

    public function database(Request $r, $id) {
        $s = $this->server($id);
        $d = $r->validate(['do' => 'required|in:create,backup,drop,lock,unlock', 'db' => ['required', 'regex:/^\w{1,32}$/'],
            'password' => ['required_if:do,create', 'nullable', 'regex:/^[\w@#%+=.-]{12,}$/'], 'confirm' => 'nullable']);
        $db = $d['db'];
        abort_if(in_array($db, ['mysql', 'sys', 'information_schema', 'performance_schema', 'root']), 403, 'System database');
        if ($d['do'] === 'backup') {
            $file = "/tmp/fleet-$db-" . bin2hex(random_bytes(8)) . '.sql.gz';
            $out = $this->sh($s, "set -o pipefail; umask 077; mysqldump --single-transaction $db | gzip > $file && chown {$s->user} $file && echo DONE");
            $local = storage_path('app/' . basename($file));
            if (!str_contains($out, 'DONE') || !Remote::download($s, $file, $local)) return back()->with('msg', "Backup failed: $out");
            $this->sh($s, "rm $file");
            return response()->download($local, "$db-" . date('Ymd-His') . '.sql.gz')->deleteFileAfterSend();
        }
        if (in_array($d['do'], ['lock', 'unlock'])) {
            $verb = $d['do'] === 'lock' ? 'lock' : 'unlock';
            $script = <<<SH
users=\$(mysql -N -e "select concat(quote(User),'@',quote(Host)) from mysql.db where replace(Db,char(92),'')='$db'")
[ -z "\$users" ] && { echo 'No separate database user found for $db'; exit 0; }
for u in \$users; do mysql -e "alter user \$u account $verb"; done
[ $verb = lock ] && for i in \$(mysql -N -e "select id from information_schema.processlist where db='$db'"); do mysql -e "kill \$i"; done
echo '$db: $verb done'

SH;
            return back()->with('msg', $this->sh($s, $script));
        }
        if ($d['do'] === 'drop' && ($d['confirm'] ?? '') !== $db) return back()->with('msg', 'Type the database name to confirm');
        $sql = $d['do'] === 'drop' ? "drop database `$db`" :
            "create database `$db`; create user '$db'@'localhost' identified by '{$d['password']}'; grant all on `$db`.* to '$db'@'localhost'";
        $out = $this->sh($s, 'echo ' . base64_encode($sql) . ' | base64 -d | mysql 2>&1 && echo Done; true');
        return back()->with('msg', $out);
    }
}
