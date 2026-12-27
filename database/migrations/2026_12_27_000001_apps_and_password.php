<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('servers', function (Blueprint $t) {
            $t->string('key_path')->nullable()->change();
            $t->text('password')->nullable(); $t->text('host_key')->nullable();
        });
        Schema::create('apps', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('server_id'); $t->string('path');
        });
    }
};
