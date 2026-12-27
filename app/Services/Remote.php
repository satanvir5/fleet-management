<?php
namespace App\Services;

use Illuminate\Support\Facades\{Crypt, DB};
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

/** SSH with key or password. Runs a script as root (needs passwordless sudo). */
class Remote
{
    public function __construct(private string $out = '', private string $err = '') {}
    public function output() { return $this->out; }
    public function errorOutput() { return $this->err; }
    public function successful() { return $this->err === '' || str_ends_with($this->out, "__OK__"); }

    private static function sftp($s): ?\phpseclib3\Net\SFTP
    {
        $c = new \phpseclib3\Net\SFTP($s->host, (int) $s->port, 10);
        if (!$s->host_key || $c->getServerPublicHostKey() !== $s->host_key) return null;
        $auth = self::auth($s);
        return $c->login($s->user, $auth) ? $c : null;
    }
    public static function upload($s, string $local, string $remote): bool {
        return (bool) self::sftp($s)?->put($remote, $local, \phpseclib3\Net\SFTP::SOURCE_LOCAL_FILE);
    }
    public static function download($s, string $remote, string $local): bool {
        return (bool) self::sftp($s)?->get($remote, $local);
    }

    private static function auth($s)
    {
        if ($s->private_key) return PublicKeyLoader::load(Crypt::decryptString($s->private_key));
        if ($s->key_path) return PublicKeyLoader::load(file_get_contents($s->key_path));
        return Crypt::decryptString($s->password);
    }

    /** Logged-in connection for a live shell */
    public static function connect($s): SSH2
    {
        $ssh = new SSH2($s->host, (int) $s->port, 10);
        abort_unless($s->host_key && $ssh->getServerPublicHostKey() === $s->host_key, 502, 'Host key not verified. Open the server page first.');
        abort_unless($ssh->login($s->user, self::auth($s)), 502, 'SSH login failed');
        return $ssh;
    }

    public static function run($s, string $script): self
    {
        try {
            $ssh = new SSH2($s->host, (int) $s->port, 10);
            $key = $ssh->getServerPublicHostKey();
            if (!$key) return new self('', 'Cannot connect.');
            if ($s->host_key && $s->host_key !== $key) return new self('', 'Server host key changed! Not connecting.');
            if (!$s->host_key) \App\Models\Server::findOrFail($s->id)->update(['host_key' => $key]);
            $auth = self::auth($s);
            if (!$ssh->login($s->user, $auth)) return new self('', 'SSH login failed.');
            $ssh->setTimeout(300);
            $ssh->enableQuietMode();
            $b64 = base64_encode(str_replace("\r", '', $script) . "\n");
            $inner = "echo $b64 | base64 -d | SYSTEMD_COLORS=0 SYSTEMD_PAGER=cat bash && printf __OK__";

            $ssh->exec('sudo -n true && printf FREE');
            if ($ssh->getExitStatus() === 0) {
                $out = (string) $ssh->exec("sudo -n bash -c '$inner'");
                return new self($out, str_ends_with($out, '__OK__') ? '' : ($ssh->getStdError() ?: 'Command failed.'));
            }

            // sudo asks for a password: type it into a terminal, never put it on the command line
            $enc = $s->sudo_password ?: $s->password;
            if (!$enc) return new self('', 'sudo needs a password. Add it under Connection settings.');
            $ssh->enablePTY();
            $ssh->exec("stty -echo -onlcr; sudo -k -S -p FLEETPW: bash -c 'echo __START__; $inner'");
            $ssh->read('FLEETPW:');
            $ssh->write(Crypt::decryptString($enc) . "\n");
            $first = $ssh->read('/__START__|FLEETPW:|not in the sudoers/', SSH2::READ_REGEX);
            if (!str_contains($first, '__START__')) {
                $ssh->disconnect();
                return new self('', 'Wrong sudo password, or this user is not allowed to use sudo.');
            }
            $out = ltrim(str_replace("\r", '', (string) $ssh->read()));
            return new self($out, str_ends_with($out, '__OK__') ? '' : (substr($out, -300) ?: 'Command failed.'));
        } catch (\Throwable $e) {
            return new self('', $e->getMessage());
        }
    }
}
