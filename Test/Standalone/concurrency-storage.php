<?php

declare(strict_types=1);

// CLI fixture only: independent processes with a real shared filesystem and
// OS flock. This is not a Magento storage or lock-provider implementation.
namespace Del001\SelfHostedCaptcha\Test\Standalone;

use Del001\SelfHostedCaptcha\Model\ChallengeValidator;
use Del001\SelfHostedCaptcha\Model\SecretProvider;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Lock\LockManagerInterface;

final class SharedCache implements CacheInterface
{
    public function __construct(private string $directory, private string $worker = 'parent') {}
    public function getFrontend() { throw new \LogicException('Not used by fixture'); }
    public function clean($tags = []) { throw new \LogicException('Not used by fixture'); }

    private function path(string $identifier): string
    {
        if (!preg_match('/\Adel001_altcha_[a-f0-9]{40}\z/', $identifier)) {
            throw new \RuntimeException('Unexpected cache identifier');
        }
        return $this->directory . '/cache-' . $identifier;
    }

    public function save($data, $identifier, $tags = [], $lifeTime = null)
    {
        $value = json_encode(['value' => $data, 'expires' => time() + (int) $lifeTime], JSON_THROW_ON_ERROR);
        return file_put_contents($this->path($identifier), $value, LOCK_EX) === strlen($value);
    }

    public function load($identifier)
    {
        $path = $this->path($identifier);
        clearstatcache(true, $path);
        if (!is_file($path)) { return false; }
        $value = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        return $value['expires'] >= time() ? $value['value'] : false;
    }

    public function remove($identifier)
    {
        $path = $this->path($identifier);
        clearstatcache(true, $path);
        if (!is_file($path) || !unlink($path)) { return false; }
        return touch($this->directory . '/consumed-' . $this->worker);
    }
}

final class SharedLock implements LockManagerInterface
{
    private array $handles = [];

    public function __construct(private string $directory, private string $worker) {}

    public function lock(string $name, int $timeout = -1): bool
    {
        if (!preg_match('/\Adel001_altcha_[a-f0-9]{40}\z/', $name) || isset($this->handles[$name])) {
            return false;
        }
        $handle = fopen($this->directory . '/lock-' . $name, 'c+b');
        if ($handle === false) { return false; }
        // Keep the lock file: unlinking it could create a second lock inode.
        $deadline = microtime(true) + max(0, $timeout);
        do {
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                touch($this->directory . '/acquired-' . $this->worker);
                // Force an actual overlap: the first holder cannot proceed
                // until another process has observed the held OS lock.
                $barrierDeadline = microtime(true) + 5;
                do {
                    if (glob($this->directory . '/contended-*')) {
                        $this->handles[$name] = $handle;
                        return true;
                    }
                    usleep(1000);
                } while (microtime(true) < $barrierDeadline);
                flock($handle, LOCK_UN);
                fclose($handle);
                return false;
            }
            touch($this->directory . '/contended-' . $this->worker);
            usleep(1000);
        } while (microtime(true) < $deadline);
        fclose($handle);
        return false;
    }

    public function unlock(string $name): bool
    {
        if (!isset($this->handles[$name])) { return false; }
        $handle = $this->handles[$name];
        unset($this->handles[$name]);
        $unlocked = flock($handle, LOCK_UN);
        return fclose($handle) && $unlocked;
    }

    public function isLocked(string $name): bool
    {
        throw new \LogicException('Not used by fixture');
    }
}

function createRaceDirectory(): string
{
    $directory = sys_get_temp_dir() . '/del001-captcha-race-' . bin2hex(random_bytes(12));
    if (!mkdir($directory, 0700)) { throw new \RuntimeException('Cannot create fixture directory'); }
    return $directory;
}

/** @return array<string, bool> */
function runRace(string $directory, SecretProvider $secret, string $payload, string $form): array
{
    if (!function_exists('pcntl_fork') || !function_exists('pcntl_waitpid')) {
        throw new \RuntimeException('PHP CLI pcntl is required for this test only');
    }
    $children = [];
    try {
        foreach (['a', 'b'] as $worker) {
            $pid = pcntl_fork();
            if ($pid === -1) { throw new \RuntimeException('Cannot fork worker'); }
            if ($pid === 0) {
                try {
                    $validator = new ChallengeValidator($secret, new SharedCache($directory, $worker), new SharedLock($directory, $worker));
                    $accepted = $validator->validate($payload, $form);
                    $result = $accepted ? 'accepted' : 'rejected';
                    if (file_put_contents($directory . '/result-' . $worker, $result) !== strlen($result)) { exit(2); }
                    exit(0);
                } catch (\Throwable $error) {
                    fwrite(STDERR, 'Worker ' . $worker . ': ' . $error->getMessage() . PHP_EOL);
                    exit(2);
                }
            }
            $children[$worker] = $pid;
        }
    } finally {
        $failed = false;
        foreach ($children as $pid) {
            $waited = pcntl_waitpid($pid, $status);
            if ($waited !== $pid || !pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) { $failed = true; }
        }
        if ($failed) { throw new \RuntimeException('Worker process failed'); }
    }
    $results = [];
    foreach (['a', 'b'] as $worker) {
        $result = file_get_contents($directory . '/result-' . $worker);
        if (!in_array($result, ['accepted', 'rejected'], true)) { throw new \RuntimeException('Missing worker result'); }
        $results[$worker] = $result === 'accepted';
    }
    return $results;
}
