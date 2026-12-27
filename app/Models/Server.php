<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Server extends Model
{
    public $timestamps = false;
    protected $guarded = [];
    protected $casts = ['name' => 'encrypted', 'host' => 'encrypted', 'user' => 'encrypted', 'port' => 'encrypted',
        'host_key' => 'encrypted', 'key_path' => 'encrypted'];
}
