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
        $domains = $this->api($h, 'DomainInfo/list_domains') ?? [];
        $names = collect([$domains['main_domain'] ?? null])->merge($domains['addon_domains'] ?? [])->merge($domains['sub_domains'] ?? [])->filter()->values();
        $status = $names->isEmpty() ? [] : Http::pool(fn ($pool) => $names->map(fn ($n) => $pool->as($n)->timeout(8)->get("https://$n"))->all());
        $dir = $r->query('dir', 'public_html');
        return view('hosting', ['list' => Hosting::all(), 'h' => $h, 'names' => $names, 'status' => $status, 'dir' => $dir,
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
        $q = $r->validate(['dir' => 'required', 'file' => 'required']);
        $data = $this->api($h, 'Fileman/get_file_content', $q);
        abort_if($data === null, 502, $this->error ?? 'Cannot read file');
        return view('hosting-edit', $q + ['h' => $h, 'text' => $data['content'] ?? '']);
    }

    public function save(Request $r, $id)
    {
        $h = Hosting::findOrFail($id);
        $q = $r->validate(['dir' => 'required', 'file' => 'required']);
        $old = $this->api($h, 'Fileman/get_file_content', $q);
        if ($old === null) return back()->with('msg', $this->error);
        // encrypted backup kept on this PC, never in the web folder
        $backup = storage_path('app/hosting-' . $h->id . '-' . time() . '-' . basename($q['file']) . '.bak');
        file_put_contents($backup, Crypt::encryptString($old['content'] ?? ''));
        $ok = $this->api($h, 'Fileman/save_file_content', $q + ['content' => str_replace("\r\n", "\n", (string) $r->input('text'))]);
        return redirect("/hosting/$id?dir=" . urlencode($q['dir']))->with('msg', $ok ? 'Saved' : $this->error);
    }

    public function destroy($id) { Hosting::whereKey($id)->delete(); return redirect('/hosting'); }
}
