<?php
namespace App\Services;

use Illuminate\Support\Facades\{Auth, DB};

class Access
{
    private static function rows($server) {
        return DB::table('access')->where(['user_id' => Auth::id(), 'server_id' => $server])->get();
    }
    public static function admin() { return Auth::user()->role === 'admin'; }

    /** $path null = needs whole-server access */
    public static function can($server, string $perm, ?string $path = null): bool {
        return self::admin() || self::rows($server)->contains(fn ($r) =>
            ($r->path === null || $r->path === $path) && in_array($perm, explode(',', $r->perms)));
    }
    public static function servers() {
        $q = \App\Models\Server::query();
        if (!self::admin()) $q->whereIn('id', DB::table('access')->where('user_id', Auth::id())->pluck('server_id'));
        return $q->get();
    }
}
