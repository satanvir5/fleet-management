<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('snapshots', function (Blueprint $t) { $t->unsignedBigInteger('server_id')->primary(); $t->longText('data'); $t->timestamp('checked_at'); });
        Schema::create('events', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('server_id'); $t->text('message'); $t->timestamp('created_at'); });
        Schema::create('login_requests', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('ip'); $t->string('status'); $t->timestamp('created_at'); });
        Schema::table('users', function (Blueprint $t) { $t->boolean('need_approval')->default(false); $t->text('totp_secret')->nullable(); });
    }
};
