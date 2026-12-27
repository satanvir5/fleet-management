<?php
namespace App\Http\Controllers;

use App\Models\Hosting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, Http};

class HostingController extends Controller
{
    private ?string $error = null;

    private function api(Hosting $h, string $call, array $args = [])
    {
        try {
            $r = Http::timeout(20)->withHeaders(['Authorization' => "cpanel {$h->username}:{$h->token}"])
                ->asForm()->post("https://{$h->host}:2083/execute/$call", $args ?: ['_' => 1])->throw()->json();
            if ($r['status'] ?? 0) return $r['data'] ?? true;
            $this->error = implode(' ', $r['errors'] ?? ['cPanel refused the request']);
        } catch (\Throwable $e) {
            $this->error = 'Cannot reach cPanel: ' . $e->getMessage();
        }
        return null;
    }

    public function index() { return view('hosting', ['list' => Hosting::all(), 'h' => null]); }

    public function store(Request $r)
    {
        $h = Hosting::create($r->validate(['name' => 'required|max:40', 'host' => ['required', 'regex:/^[a-z0-9.-]+$/i'],
            'username' => ['required', 'regex:/^[a-z0-9_-]+$/i'], 'token' => 'required']));
        return redirect("/hosting/{$h->id}");
    }

    public function show(Request $r, $id)
    {
        $h = Hosting::findOrFail($id);
        $data = $this->api($h, 'DomainInfo/domains_data', ['format' => 'hash']) ?? [];
        $sites = collect([$data['main_domain'] ?? null])->merge($data['addon_domains'] ?? [])->merge($data['sub_domains'] ?? [])
            ->filter()->mapWithKeys(fn ($d) => [$d['domain'] => preg_replace('#^/home\d*/[^/]+/?#', '', $d['documentroot'])]);
        $names = $sites->keys();
        $status = $names->isEmpty() ? [] : Http::pool(fn ($pool) => $names->map(fn ($n) => $pool->as($n)->timeout(8)->get("https://$n"))->all());
        $dir = (string) $r->query('dir', '');
        return view('hosting', ['list' => Hosting::all(), 'h' => $h, 'sites' => $sites, 'status' => $status, 'dir' => $dir,
            'quota' => $this->api($h, 'Quota/get_quota_info'), 'dbs' => $this->api($h, 'Mysql/list_databases') ?? [],
            'files' => $this->api($h, 'Fileman/list_files', ['dir' => $dir, 'show_hidden' => 1]) ?? [], 'error' => $this->error]);
    }

    public function database(Request $r, $id)
    {
        $h = Hosting::findOrFail($id);
        $d = $r->validate(['db' => ['required', 'regex:/^\w+$/'], 'password' => 'required|min:12']);
        $name = "{$h->username}_{$d['db']}";
        $ok = $this->api($h, 'Mysql/create_database', ['name' => $name])
            && $this->api($h, 'Mysql/create_user', ['name' => $name, 'password' => $d['password']])
            && $this->api($h, 'Mysql/set_privileges_on_database', ['user' => $name, 'database' => $name, 'privileges' => 'ALL PRIVILEGES']);
        return back()->with('msg', $ok ? "Database and user $name created" : $this->error);
    }

    public function edit(Request $r, $id)
    {
        $h = Hosting::findOrFail($id);
        $q = ['dir' => (string) $r->input('dir'), 'file' => $r->validate(['file' => 'required'])['file']];
        $data = $this->api($h, 'Fileman/get_file_content', $q);
        abort_if($data === null, 502, $this->error ?? 'Cannot read file');
        return view('hosting-edit', $q + ['h' => $h, 'text' => $data['content'] ?? '']);
    }

    public function save(Request $r, $id)
    {
        $h = Hosting::findOrFail($id);
        $q = ['dir' => (string) $r->input('dir'), 'file' => $r->validate(['file' => 'required'])['file']];
        $old = $this->api($h, 'Fileman/get_file_content', $q);
        if ($old === null) return back()->with('msg', $this->error);
        // encrypted backup kept on this PC, never in the web folder
        $backup = storage_path('app/hosting-' . $h->id . '-' . time() . '-' . basename($q['file']) . '.bak');
        file_put_contents($backup, Crypt::encryptString($old['content'] ?? ''));
        $ok = $this->api($h, 'Fileman/save_file_content', $q + ['content' => str_replace("\r\n", "\n", (string) $r->input('text'))]);
        return redirect("/hosting/$id?dir=" . urlencode($q['dir']))->with('msg', $ok ? 'Saved' : $this->error);
    }

    /** Maintenance page on/off through a marked block in .htaccess */
    public function power(Request $r, $id)
    {
        $h = Hosting::findOrFail($id);
        $d = $r->validate(['dir' => 'required', 'do' => 'required|in:down,up']);
        $list = $this->api($h, 'Fileman/list_files', ['dir' => $d['dir'], 'show_hidden' => 1]);
        if ($list === null) return back()->with('msg', $this->error);
        $q = ['dir' => $d['dir'], 'file' => '.htaccess'];
        $text = '';
        if (collect($list)->contains('file', '.htaccess')) {
            $file = $this->api($h, 'Fileman/get_file_content', $q);
            if ($file === null) return back()->with('msg', $this->error);   // never overwrite what we could not read
            $text = $file['content'] ?? '';
        }
        file_put_contents(storage_path("app/htaccess-{$h->id}-" . time() . '.bak'), Crypt::encryptString($text));
        $text = preg_replace('/# FLEET-DOWN.*?# FLEET-END\n/s', '', $text);
        if ($d['do'] === 'down') $text = "# FLEET-DOWN\nRewriteEngine On\nRewriteRule ^ - [R=503,L]\n# FLEET-END\n" . $text;
        $ok = $this->api($h, 'Fileman/save_file_content', $q + ['content' => $text]);
        return back()->with('msg', $ok ? "Site is now {$d['do']}" : $this->error);
    }

    public function ssh(Request $r, $id)
    {
        $d = $r->validate(['port' => 'required|integer|between:1,65535', 'key_file' => 'required|file|max:32', 'passphrase' => 'nullable']);
        $key = $r->file('key_file')->get();
        try { \phpseclib3\Crypt\PublicKeyLoader::loadPrivateKey($key, $d['passphrase'] ?? false); }
        catch (\Throwable $e) { return back()->with('msg', 'Key or passphrase is not correct'); }
        Hosting::findOrFail($id)->update(['port' => $d['port'], 'ssh_key' => $key, 'passphrase' => $d['passphrase'] ?? null, 'host_key' => null]);
        return back()->with('msg', 'SSH key saved');
    }

    public function terminal(Request $r, $id)
    {
        abort_unless(auth()->user()->totp_secret, 403, 'Enable two-step login first.');
        $h = Hosting::findOrFail($id);
        if ($r->isMethod('get')) return view('terminal', ['server' => $h, 'url' => "/hosting/$id/terminal", 'start' => '.']);
        $d = $r->validate(['command' => 'required|max:2000', 'dir' => ['required', "regex:#^[^'\n]+$#"]]);
        $fail = fn ($m) => response()->json(['out' => $m, 'cwd' => $d['dir']]);
        if (!$h->ssh_key) return $fail('Add an SSH key on the hosting page first.');
        try {
            $ssh = new \phpseclib3\Net\SSH2($h->host, (int) $h->port, 10);
            $hostKey = $ssh->getServerPublicHostKey();
            if (!$hostKey || ($h->host_key && $h->host_key !== $hostKey)) return $fail('Cannot verify the host. Not connecting.');
            if (!$ssh->login($h->username, \phpseclib3\Crypt\PublicKeyLoader::load($h->ssh_key, $h->passphrase ?: false))) return $fail('SSH login failed. Is the key authorized in cPanel?');
            if (!$h->host_key) $h->update(['host_key' => $hostKey]);
            $ssh->setTimeout(50);
            $inner = base64_encode('eval "$(echo ' . base64_encode($d['command']) . ' | base64 -d)" 2>&1' . "\nprintf '\\n@@CWD@@%s' \"\$PWD\"");
            $out = (string) $ssh->exec("cd '{$d['dir']}' && timeout 45 bash -c \"\$(echo $inner | base64 -d)\" </dev/null 2>&1 | head -c 100000");
        } catch (\Throwable $e) { return $fail($e->getMessage()); }
        $p = explode('@@CWD@@', $out);
        return response()->json(['out' => rtrim($p[0]), 'cwd' => isset($p[1]) ? trim($p[1]) : $d['dir']], 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function destroy($id) { Hosting::whereKey($id)->delete(); return redirect('/hosting'); }
}
