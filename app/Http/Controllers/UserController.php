<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash};

class UserController extends Controller
{
    public function login(Request $r)
    {
        if (!Auth::attempt($r->only('username', 'password') + ['is_active' => 1]))
            return back()->with('msg', 'Wrong login or inactive user');
        $r->session()->regenerate();
        return redirect()->intended('/');
    }
    public function logout(Request $r) { Auth::logout(); $r->session()->invalidate(); return redirect('/login'); }

    public function index() {
        return view('users', ['users' => DB::table('users')->get(), 'servers' => \App\Models\Server::query()->get(),
            'access' => DB::table('access')->get()->groupBy('user_id')]);
    }
    public function store(Request $r) {
        $d = $r->validate(['username' => 'required|alpha_dash|max:40|unique:users', 'password' => 'required|min:10', 'role' => 'required|in:admin,user']);
        DB::table('users')->insert(['username' => $d['username'], 'name' => $d['username'], 'role' => $d['role'], 'is_active' => true, 'need_approval' => $r->boolean('need_approval'),
            'email' => uniqid() . '@fleet.local', 'password' => Hash::make($d['password']), 'created_at' => now()]);
        return back()->with('msg', "User {$d['username']} created");
    }
    public function update(Request $r, $id) {
        $d = $r->validate(['username' => "required|alpha_dash|max:40|unique:users,username,$id", 'role' => 'required|in:admin,user',
            'is_active' => 'required|boolean', 'password' => 'nullable|min:10']);
        if ($id == Auth::id() && ($d['role'] !== 'admin' || !$d['is_active']))
            return back()->with('msg', 'You cannot deactivate or demote your own account');
        $save = ['need_approval' => $r->boolean('need_approval'), 'username' => $d['username'], 'name' => $d['username'], 'role' => $d['role'], 'is_active' => $d['is_active'], 'updated_at' => now()];
        if (!empty($d['password'])) $save['password'] = Hash::make($d['password']);
        DB::table('users')->where('id', $id)->update($save);
        return back()->with('msg', "User {$d['username']} updated");
    }
    public function grant(Request $r, $id) {
        $d = $r->validate(['server_id' => 'required|exists:servers,id', 'path' => 'nullable', 'perms' => 'required|array',
            'perms.*' => 'in:view,services,db,apps,config']);
        DB::table('access')->insert(['user_id' => $id, 'server_id' => $d['server_id'],
            'path' => $d['path'] ?? null, 'perms' => implode(',', $d['perms'])]);
        return back();
    }
    public function revoke($id) { DB::table('access')->delete($id); return back(); }
}
