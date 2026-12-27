<?php
namespace App\Http\Controllers;

use App\Services\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Crypt, DB};

class SecurityController extends Controller
{
    public function dashboard()
    {
        $servers = Access::servers()->filter(fn ($s) => Access::can($s->id, 'view'));
        $cards = $servers->map(function ($s) {
            $row = DB::table('snapshots')->where('server_id', $s->id)->first();
            $data = collect($row ? json_decode(Crypt::decryptString($row->data), true) : [])
                ->reject(fn ($v, $k) => str_starts_with($k, 'file ') || str_starts_with($k, 'port '));
            $down = $data->filter(fn ($v) => in_array($v, ['inactive', 'failed', 'offline', 'disabled', 'down', 'STOPPED', 'FATAL', 'EXITED', 'BACKOFF']));
            return (object) ['s' => $s, 'down' => $down, 'up' => $data->diffKeys($down), 'at' => $row?->checked_at,
                'bad' => !$row || $down->isNotEmpty(), 'offline' => ($data['server connection'] ?? null) === 'offline'];
        });
        $events = DB::table('events')->whereIn('server_id', $servers->pluck('id'))->orderByDesc('id')->limit(30)->get();
        return view('dashboard', compact('cards', 'events', 'servers'));
    }

    private function totp(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) $bits .= str_pad(decbin(strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $c)), 5, '0', STR_PAD_LEFT);
        $key = implode('', array_map(fn ($b) => chr(bindec($b)), str_split(substr($bits, 0, 160), 8)));
        $h = hash_hmac('sha1', pack('J', $step), $key, true);
        $n = unpack('N', substr($h, ord($h[19]) & 15, 4))[1] & 0x7fffffff;
        return str_pad($n % 1000000, 6, '0', STR_PAD_LEFT);
    }

    private function codeOk(string $secret, ?string $code): bool
    {
        $now = intdiv(time(), 30);
        return collect([-1, 0, 1])->contains(fn ($d) => hash_equals($this->totp($secret, $now + $d), (string) $code));
    }

    public function login(Request $r)
    {
        $cred = $r->only('username', 'password') + ['is_active' => 1];
        if (!Auth::validate($cred)) return back()->with('msg', 'Wrong login');
        $u = DB::table('users')->where('username', $r->username)->first();
        if ($u->totp_secret && !$this->codeOk(Crypt::decryptString($u->totp_secret), $r->code)) return back()->with('msg', 'Wrong login');
        if ($u->need_approval && $u->role !== 'admin') {
            $id = DB::table('login_requests')->insertGetId(['user_id' => $u->id, 'ip' => $r->ip(), 'status' => 'pending', 'created_at' => now()]);
            session(['pending' => $id]);
            return redirect('/wait');
        }
        Auth::loginUsingId($u->id); $r->session()->regenerate();
        return redirect('/');
    }

    public function wait(Request $r)
    {
        $q = DB::table('login_requests')->where('id', session('pending'))->where('created_at', '>', now()->subMinutes(10))->first();
        if (!$q || $q->status === 'rejected') return redirect('/login')->with('msg', 'Not approved');
        if ($q->status !== 'approved') return response('<meta http-equiv="refresh" content="5">Waiting for admin approval…');
        DB::table('login_requests')->where('id', $q->id)->update(['status' => 'used']);
        Auth::loginUsingId($q->user_id); $r->session()->regenerate(); session()->forget('pending');
        return redirect('/');
    }

    public function index()
    {
        if (!Auth::user()->totp_secret && !session('new_secret')) {
            session(['new_secret' => collect(range(1, 32))->map(fn () => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[random_int(0, 31)])->implode('')]);
        }
        return view('security', ['users' => DB::table('users')->where('role', 'user')->get(),
            'requests' => DB::table('login_requests')->join('users', 'users.id', '=', 'user_id')->where('status', 'pending')
                ->where('login_requests.created_at', '>', now()->subMinutes(10))->get(['login_requests.id', 'username', 'ip'])]);
    }

    public function update(Request $r)
    {
        if ($r->has('request')) DB::table('login_requests')->where('id', $r->input('request'))->where('status', 'pending')->update(['status' => $r->decision === 'yes' ? 'approved' : 'rejected']);
        if ($r->has('toggle')) DB::table('users')->where('id', $r->toggle)->update(['need_approval' => DB::raw('NOT need_approval')]);
        if ($r->filled('code')) {
            $secret = (string) session('new_secret');
            if (!$secret || !$this->codeOk($secret, $r->code)) return back()->with('msg', 'Wrong code');
            DB::table('users')->where('id', Auth::id())->update(['totp_secret' => Crypt::encryptString($secret)]);
            session()->forget('new_secret');
        }
        return back()->with('msg', 'Saved');
    }
}
