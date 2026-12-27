<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('servers', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('host'); $t->string('user'); $t->string('key_path');
        });
        Schema::create('items', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('server_id'); $t->string('type'); $t->string('name'); $t->string('target');
        });
    }
};
