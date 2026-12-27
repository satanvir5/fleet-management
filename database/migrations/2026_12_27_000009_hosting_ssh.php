<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('hostings', function (Blueprint $t) {
            $t->unsignedInteger('port')->default(22); $t->text('ssh_key')->nullable(); $t->text('passphrase')->nullable(); $t->text('host_key')->nullable();
        });
    }
};
