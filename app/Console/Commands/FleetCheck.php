<?php
namespace App\Console\Commands;

use App\Services\Remote;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Crypt, DB};

class FleetCheck extends Command
{
    protected $signature = 'fleet:check {--watch : repeat every 60 seconds}';
    protected $description = 'Check all servers and report what changed';

    private const SCRIPT = <<<'SH'
for u in $(systemctl list-unit-files --type=service --no-legend | awk '{print $1}' | grep -E '^(nginx|apache2|mysql|mariadb|postgresql|redis-server|mongod|supervisor|cron|docker|php[0-9.]*-fpm)\.service'); do echo "service|${u%.service}|$(systemctl is-active $u)"; done
command -v supervisorctl >/dev/null && supervisorctl status | awk '{print "supervisor|"$1"|"$2}'
for f in /etc/cron.d/*; do case $f in *.disabled) echo "cron|$(basename $f .disabled)|disabled";; *) echo "cron|$(basename $f)|enabled";; esac; done
for f in /var/www/*/storage/framework; do [ -d "$f" ] && { [ -e $f/down ] && s=down || s=up; echo "app|${f%/storage/framework}|$s"; }; done
for f in /etc/nginx/sites-available/*; do [ -e "/etc/nginx/sites-enabled/${f##*/}" ] && s=enabled || s=disabled; echo "website|${f##*/}|$s"; done
ss -tlnH | awk '{n=split($4,a,":"); print "port|"a[n]"|listening"}' | sort -u
for f in /etc/passwd /etc/crontab /etc/cron.d/* /var/spool/cron/crontabs/* /root/.ssh/authorized_keys /home/*/.ssh/authorized_keys /etc/nginx/sites-available/* /var/www/*/.env; do
  [ -f "$f" ] && echo "file|$f|$(sha256sum "$f" | cut -c1-16)"; done
true
SH;

    public function handle()
    {
        do {
            foreach (\App\Models\Server::query()->get() as $s) $this->check($s);
            if ($this->option('watch')) sleep(60);
        } while ($this->option('watch'));
    }

    private function check($s): void
    {
        $res = Remote::run($s, self::SCRIPT);
        $row = DB::table('snapshots')->where('server_id', $s->id)->first();
        $old = $row ? json_decode(Crypt::decryptString($row->data), true) : null;
        $new = [];
        if ($res->successful()) {
            foreach (explode("\n", str_replace('__OK__', '', $res->output())) as $line) {
                $p = explode('|', trim($line));
                if (count($p) === 3) $new["$p[0] $p[1]"] = $p[2];
            }
            $new['server connection'] = 'online';
        } else {
            $new = array_merge($old ?? [], ['server connection' => 'offline']);
        }
        $changes = [];
        if ($old !== null) {
            foreach ($new + $old as $k => $_) {
                [$a, $b] = [$old[$k] ?? 'missing', $new[$k] ?? 'removed'];
                if ($a !== $b) $changes[] = str_starts_with($k, 'file ') ? "$k was " . ($a === 'missing' ? 'created' : ($b === 'removed' ? 'deleted' : 'changed')) : "$k: $a → $b";
            }
        }
        foreach ($changes as $c) {
            DB::table('events')->insert(['server_id' => $s->id, 'message' => Crypt::encryptString($c), 'created_at' => now()]);
            $this->warn(now()->format('H:i') . " {$s->name}: $c");
        }
        if (!$changes) $this->line(now()->format('H:i') . " {$s->name}: {$new['server connection']}, no change");
        DB::table('snapshots')->updateOrInsert(['server_id' => $s->id], ['data' => Crypt::encryptString(json_encode($new)), 'checked_at' => now()]);
    }
}
