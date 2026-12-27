<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Hash};

class FleetAdmin extends Command
{
    protected $signature = 'fleet:admin {username}';
    protected $description = 'Create an admin user or reset its password';

    public function handle()
    {
        $name = $this->argument('username');
        $pass = (string) $this->secret('Password (at least 10 characters)');
        if (strlen($pass) < 10) { $this->error('Too short'); return 1; }
        DB::table('users')->updateOrInsert(['username' => $name], ['name' => $name,
            'email' => "$name@fleet.local", 'password' => Hash::make($pass), 'role' => 'admin', 'totp_secret' => null, 'is_active' => true]);
        $this->info('Admin saved');
    }
}
