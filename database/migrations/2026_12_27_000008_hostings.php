<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('hostings', function (Blueprint $t) { $t->id(); $t->text('name'); $t->text('host'); $t->text('username'); $t->text('token'); });
    }
};
