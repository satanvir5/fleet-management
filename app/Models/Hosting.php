<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Hosting extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['name' => 'encrypted', 'host' => 'encrypted', 'username' => 'encrypted', 'token' => 'encrypted',
        'ssh_key' => 'encrypted', 'passphrase' => 'encrypted', 'host_key' => 'encrypted'];
}
