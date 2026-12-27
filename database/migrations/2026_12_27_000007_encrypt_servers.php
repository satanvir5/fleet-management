<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Crypt, DB, Schema};

return new class extends Migration {
    public function up(): void {
        $cols = ['name', 'host', 'user', 'port', 'host_key', 'key_path'];
        Schema::table('servers', function (Blueprint $t) use ($cols) {
            foreach ($cols as $c) $t->text($c)->nullable()->change();
        });
        foreach (DB::table('servers')->get() as $row) {
            $save = [];
            foreach ($cols as $c) {
                if ($row->$c === null) continue;
                try { Crypt::decryptString($row->$c); }           // already encrypted
                catch (\Throwable $e) { $save[$c] = Crypt::encryptString((string) $row->$c); }
            }
            if ($save) DB::table('servers')->where('id', $row->id)->update($save);
        }
    }
};
