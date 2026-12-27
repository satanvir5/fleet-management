<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log, Process};

class FleetController extends Controller
{
    private const NAME = 'regex:/^\w[\w@.:-]*$/';

    private function server($id) { return \App\Models\Server::query()->find($id) ?? abort(404); }

    private function ssh($s, string $script) { return \App\Services\Remote::run($s, $script); }

    public function index() { return view('fleet', ['servers' => \App\Services\Access::servers(), 'server' => null]); }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|max:40', 'host' => ['required', 'regex:/^[a-z0-9][a-z0-9.-]*$/i'],
            'user' => ['required', 'regex:/^[a-z_][a-z0-9_-]*$/'], 'port' => 'required|integer|between:1,65535',
            'key_file' => 'nullable|required_without:password|file|max:32', 'password' => 'nullable', 'sudo_password' => 'nullable',
        ]);
        unset($d['key_file']);
        $enc = fn ($v) => \Illuminate\Support\Facades\Crypt::encryptString($v);
        if ($r->hasFile('key_file')) {
            $key = $r->file('key_file')->get();
            try { \phpseclib3\Crypt\PublicKeyLoader::loadPrivateKey($key); }
            catch (\Throwable $e) { return back()->withErrors('That file is not a usable private key (keys with a passphrase are not supported).')->withInput(); }
            $d['private_key'] = $enc($key);
        }
        foreach (['password', 'sudo_password'] as $f) if (!empty($d[$f])) $d[$f] = $enc($d[$f]);
        $id = \App\Models\Server::create($d)->id;
        return redirect("/servers/$id");
    }

    public function show($id)
    {
        $s = $this->server($id);
        $items = DB::table('items')->where('server_id', $id)->get();
        $script = <<<'SH'
echo "ok|server|online"
for u in $(systemctl list-unit-files --type=service --state=enabled --no-legend | awk '{print $1}' | grep -v '@'); do
  echo "systemd|${u%.service}|$(systemctl is-active $u)"; done
command -v supervisorctl >/dev/null && sudo -n supervisorctl status | awk '{print "supervisor|"$1"|"$2}'
for f in /etc/cron.d/*; do n=${f##*/}; case $n in *.disabled) echo "cron|${n%.disabled}|disabled";; *.*) ;; *) echo "cron|$n|enabled";; esac; done
ss -tlnH | awk '{n=split($4,a,":"); print a[n]}' | sort -un | sed 's/.*/port|&|listening/'
sudo -n find /var/www /srv /opt /home -maxdepth 3 \( -name artisan -o -name manage.py -o -name package.json \) -not -path '*/node_modules/*' -printf 'project|%h|%f\n' 2>/dev/null

SH;
        foreach ($items as $i) {
            if ($i->type === 'app') {
                $script .= "echo \"app|{$i->id}|\$(curl -s -o /dev/null -m 4 -w '%{http_code}' '{$i->target}')\"\n";
            } else {
                [$h, $p] = explode(':', $i->target);
                $script .= "timeout 3 bash -c '</dev/tcp/$h/$p' 2>/dev/null && echo 'db|{$i->id}|up' || echo 'db|{$i->id}|down'\n";
            }
        }
        $res = $this->ssh($s, $script);
        $rows = [];
        foreach (explode("\n", $res->output()) as $line) {
            $p = explode('|', trim($line), 3);
            if (count($p) === 3) $rows[$p[0]][$p[1]] = $p[2];
        }
        return view('fleet', ['servers' => \App\Services\Access::servers(), 'server' => $s, 'items' => $items,
            'rows' => $rows, 'error' => isset($rows['ok']) ? null : $res->errorOutput()]);
    }

    public function settings(Request $r, $id)
    {
        $this->server($id);
        $d = $r->validate(['port' => 'required|integer|between:1,65535', 'sudo_password' => 'nullable']);
        if (empty($d['sudo_password'])) unset($d['sudo_password']);
        else $d['sudo_password'] = \Illuminate\Support\Facades\Crypt::encryptString($d['sudo_password']);
        \App\Models\Server::findOrFail($id)->update($d);
        return back()->with('msg', 'Connection settings saved');
    }

    public function addItem(Request $r, $id)
    {
        $this->server($id);
        $d = $r->validate(['type' => 'required|in:app,db', 'name' => 'required|max:40', 'target' => ['required',
            $r->type === 'app' ? 'regex:#^https?://[\w.-]+(:\d+)?(/[\w./-]*)?$#' : 'regex:/^[\w.-]+:\d{1,5}$/']]);
        DB::table('items')->insert($d + ['server_id' => $id]);
        return back();
    }

    public function removeItem($id, $item) { DB::table('items')->where(['server_id' => $id, 'id' => $item])->delete(); return back(); }

    public function destroy($id)
    {
        foreach (['items', 'apps', 'access', 'snapshots', 'events'] as $table) DB::table($table)->where('server_id', $id)->delete();
        \App\Models\Server::whereKey($id)->delete();
        return redirect('/');
    }

    public function action(Request $r, $id)
    {
        $s = $this->server($id);
        $d = $r->validate(['kind' => 'required|in:systemd,supervisor,cron,port,db', 'target' => ['required', self::NAME],
            'do' => 'required|in:start,stop,restart,enable,disable,block,unblock']);
        [$k, $t, $do] = [$d['kind'], $d['target'], $d['do']];
        $ufw = $do === 'block' ? 'sudo -n ufw prepend' : 'sudo -n ufw delete';
        $cmd = null;
        if (in_array($k, ['systemd', 'supervisor']) && in_array($do, ['start', 'stop', 'restart']) && !in_array($t, ['ssh', 'sshd'])) {
            $cmd = 'sudo -n ' . ($k === 'systemd' ? 'systemctl' : 'supervisorctl') . " $do '$t'";
        } elseif ($k === 'cron' && in_array($do, ['enable', 'disable'])) {
            [$from, $to] = $do === 'disable' ? [$t, "$t.disabled"] : ["$t.disabled", $t];
            $cmd = "sudo -n mv '/etc/cron.d/$from' '/etc/cron.d/$to'";
        } elseif ($k === 'port' && in_array($do, ['block', 'unblock']) && ctype_digit($t) && $t !== '22' && $t !== (string) $s->port) {
            $cmd = "$ufw deny $t/tcp";
        } elseif ($k === 'db' && in_array($do, ['block', 'unblock'])) {
            $item = DB::table('items')->where(['server_id' => $id, 'id' => $t, 'type' => 'db'])->first();
            [$h, $p] = explode(':', $item->target ?? ':');
            if (filter_var($h, FILTER_VALIDATE_IP) && $p !== '22') $cmd = "$ufw deny out to $h port " . (int) $p . ' proto tcp';
        }
        if (!$cmd) return back()->with('msg', 'This action is not allowed. DB blocking needs an IP address.');
        $res = $this->ssh($s, $cmd);
        Log::info('fleet', ['server' => $s->name, 'cmd' => $cmd, 'ok' => $res->successful()]);
        return back()->with('msg', $res->successful() ? "Done: $do $t" : 'Failed: ' . $res->errorOutput());
    }
}
