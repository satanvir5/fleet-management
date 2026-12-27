<?php
namespace App\Http\Controllers;

use App\Services\{Access, Remote};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log};

class AppController extends Controller
{
    private function server($id) { return \App\Models\Server::query()->find($id) ?? abort(404); }

    private function call($s, array $args)
    {
        $args['extra'] = DB::table('apps')->where('server_id', $s->id)->pluck('path')->all();
        $code = file_get_contents(resource_path('fleet.py'))
            . "\nprint('@@'+json.dumps(main(json.loads(base64.b64decode('" . base64_encode(json_encode($args)) . "')))))";
        $res = Remote::run($s, "echo " . base64_encode($code) . " | base64 -d | python3");
        $parts = explode("\n@@", "\n" . $res->output());
        abort_if(count($parts) < 2, 502, $res->errorOutput() ?: 'Scan failed');
        return json_decode(str_replace('__OK__', '', end($parts)), true);
    }

    public function index($id)
    {
        $s = $this->server($id);
        $error = null; $data = [];
        try { $data = $this->call($s, ['op' => 'scan']); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $error = $e->getMessage(); }
        $data += ['apps' => [], 'services' => [], 'dbservers' => [], 'cron' => [], 'ports' => []];
        if (!Access::can($id, 'view')) {   // app-only users see only their projects
            $paths = DB::table('access')->where(['user_id' => auth()->id(), 'server_id' => $id])->pluck('path');
            $data = ['apps' => array_filter($data['apps'], fn ($a) => $paths->contains(null) || $paths->contains($a['path'])),
                'services' => [], 'dbservers' => [], 'cron' => [], 'ports' => []];
        }
        return view('apps', $data + ['links' => DB::table('apps')->where('server_id', $id)->pluck('url', 'path'), 'server' => $s, 'error' => $error, 'servers' => Access::servers()]);
    }

    public function add(Request $r, $id)
    {
        $d = $r->validate(['path' => 'required', 'url' => ['nullable', 'regex:#^https?://[^\s"\'<>]+$#i']]);
        if (!$r->has('url')) {   // adding a folder by hand: admin only
            abort_unless(Access::admin(), 403);
            abort_unless(preg_match('#^/(var/www|srv|opt|home)/[\w./-]+$#', $d['path']) && !str_contains($d['path'], '..'), 422, 'Folder must be inside /var/www, /srv, /opt or /home');
            $d['path'] = rtrim($d['path'], '/');
        }
        DB::table('apps')->updateOrInsert(['server_id' => $this->server($id)->id, 'path' => $d['path']], ['url' => $d['url'] ?? null]);
        return back()->with('msg', 'Link saved');
    }

    public function power(Request $r, $id)
    {
        $msg = $this->call($this->server($id), ['op' => 'power', 'path' => $r->input('path'), 'up' => $r->input('up') === '1']);
        Log::info('app power', $r->only('path', 'up'));
        return back()->with('msg', $msg);
    }

    public function edit(Request $r, $id)
    {
        $s = $this->server($id);
        $d = $r->only('path', 'file');
        if (!$r->filled('file')) {
            $dir = $r->input('dir', $r->input('path'));
            return view('files', ['server' => $s, 'path' => $d['path'], 'dir' => $dir,
                'entries' => $this->call($s, ['op' => 'ls', 'path' => $d['path'], 'dir' => $dir])]);
        }
        return view('edit', $d + ['server' => $s] + $this->call($s, ['op' => 'read'] + $d));
    }

    public function save(Request $r, $id)
    {
        $msg = $this->call($this->server($id), ['op' => 'write', 'path' => $r->input('path'), 'file' => $r->input('file'),
            'hash' => $r->input('hash'), 'text' => str_replace("\r\n", "\n", (string) $r->input('text'))]);
        Log::info('config saved', $r->only('file'));
        return redirect("/servers/$id/apps")->with('msg', $msg);
    }
}
