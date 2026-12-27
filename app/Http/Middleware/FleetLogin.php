<?php
namespace App\Http\Middleware;

use App\Services\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Log};

class FleetLogin
{
    public function handle(Request $r, Closure $next)
    {
        if (!Auth::check()) return redirect()->guest('/login');
        if (!Auth::user()->is_active) { Auth::logout(); return redirect('/login'); }
        abort_unless(Access::admin() || $this->allowed($r), 403, 'You do not have access.');
        if (!$r->isMethod('get')) Log::info('audit', ['user' => Auth::user()->username, 'url' => $r->path(),
            'input' => $r->except('_token', 'password', 'text', 'data', 'token', 'passphrase')]);
        return $next($r);
    }

    private function allowed(Request $r): bool
    {
        $uri = $r->route()->uri(); $id = $r->route('id'); $path = (string) $r->input('path');
        return match (true) {
            $uri === '/' => true,
            $uri === 'servers/{id}' => $r->isMethod('get') && DB::table('access')->where(['user_id' => Auth::id(), 'server_id' => $id])->exists(),
            $uri === 'servers/{id}/items' => Access::can($id, $r->input('type') === 'db' ? 'db' : 'apps'),
            $uri === 'servers/{id}/items/{item}' => Access::can($id,
                DB::table('items')->where('id', $r->route('item'))->value('type') === 'db' ? 'db' : 'apps'),
            $uri === 'servers/{id}/action' => Access::can($id, $r->input('kind') === 'db' ? 'db' : 'services'),
            $uri === 'servers/{id}/apps' && $r->isMethod('get') => DB::table('access')
                ->where(['user_id' => Auth::id(), 'server_id' => $id])->exists(),
            $uri === 'servers/{id}/apps', $uri === 'servers/{id}/apps/power' => Access::can($id, 'apps', $path),
            $uri === 'servers/{id}/apps/config' => Access::can($id, 'config', $path),
            default => false,   // users, add/remove server: admin only
        };
    }
}
