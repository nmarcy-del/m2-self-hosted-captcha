<?php

declare(strict_types=1);

// CLI only. Real SDK + actual module classes, with a shared file-cache fixture
// and OS locks instead of Magento's native providers.
namespace Magento\Framework\App {
    interface CacheInterface {
        public function getFrontend();
        public function load($identifier);
        public function save($data, $identifier, $tags = [], $lifeTime = null);
        public function remove($identifier);
        public function clean($tags = []);
    }
    class DeploymentConfig {
        public function __construct(private string $key) {}
        public function get($path = null, $default = null) {
            return $path === 'crypt/key' ? $this->key : $default;
        }
    }
}
namespace Magento\Framework\Lock {
    interface LockManagerInterface {
        public function lock(string $name, int $timeout = -1): bool;
        public function unlock(string $name): bool;
        public function isLocked(string $name): bool;
    }
}
namespace {
    use AltchaOrg\Altcha\Algorithm\Pbkdf2;
    use AltchaOrg\Altcha\Altcha;
    use AltchaOrg\Altcha\Challenge;
    use AltchaOrg\Altcha\Payload;
    use AltchaOrg\Altcha\SolveChallengeOptions;
    use AltchaOrg\Altcha\VerifySolutionOptions;
    use Composer\InstalledVersions;
    use Del001\SelfHostedCaptcha\Model\ChallengeGenerator;
    use Del001\SelfHostedCaptcha\Model\SecretProvider;
    use Del001\SelfHostedCaptcha\Test\Standalone\SharedCache;
    use function Del001\SelfHostedCaptcha\Test\Standalone\createRaceDirectory;
    use function Del001\SelfHostedCaptcha\Test\Standalone\runRace;
    use Magento\Framework\App\DeploymentConfig;

    if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_file($argv[1]) || !function_exists('pcntl_fork')) {
        fwrite(STDERR, "Usage (PHP CLI with pcntl): php concurrency-contract.php /isolated/project/vendor/autoload.php\n");
        exit(2);
    }
    error_reporting(E_ALL);
    set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $level)) { return false; }
        throw new \ErrorException($message, 0, $level, $file, $line);
    });
    require $argv[1];
    $sdkDir = InstalledVersions::getInstallPath('altcha-org/altcha');
    $sdkSource = realpath($sdkDir . '/src/Altcha.php');
    if (InstalledVersions::getVersion('altcha-org/altcha') !== '2.4.0.0'
        || InstalledVersions::getReference('altcha-org/altcha') !== '4de2c0c2909a567428ca566a749af23ddffa58e2'
        || $sdkSource === false
        || realpath((new \ReflectionClass(Altcha::class))->getFileName()) !== $sdkSource
        || hash('sha1', 'blob ' . filesize($sdkSource) . "\0" . file_get_contents($sdkSource))
            !== 'ac36f1acee592a7651ab968e880e5014a7197f0b') {
        throw new \RuntimeException('Unexpected ALTCHA SDK version, reference or source.');
    }
    $root = dirname(__DIR__, 2);
    foreach (['SecretProvider', 'ChallengeGenerator', 'ChallengeValidator'] as $class) {
        require $root . '/Model/' . $class . '.php';
    }
    require __DIR__ . '/concurrency-storage.php';
    umask(0077);
    $directory = createRaceDirectory();
    echo 'PHP: ' . PHP_VERSION . "\nALTCHA: 2.4.0 (verified source reference and Altcha.php blob)\n";
    echo 'Race evidence: ' . $directory . "\n";

    $checks = 0;
    function check(bool $condition, string $label): void {
        global $checks;
        if (!$condition) { throw new \RuntimeException('FAIL: ' . $label); }
        ++$checks;
        echo 'PASS: ' . $label . "\n";
    }
    $form = 'user_login';
    $secret = new SecretProvider(new DeploymentConfig(bin2hex(random_bytes(32))));
    $cache = new SharedCache($directory);
    $issued = (new ChallengeGenerator($secret, $cache))->generate($form);
    $key = 'del001_altcha_' . substr(hash('sha256', $issued['signature']), 0, 40);
    $challenge = Challenge::fromArray($issued);
    $sdk = new Altcha(hmacSignatureSecret: $secret->getSignatureSecret($form), hmacKeySignatureSecret: $secret->getKeySignatureSecret($form));
    $solution = $sdk->solveChallenge(new SolveChallengeOptions(challenge: $challenge, algorithm: new Pbkdf2(), timeout: 90.0));
    if ($solution === null) { throw new \RuntimeException('Local challenge solving timed out'); }
    $payload = new Payload($challenge, $solution);
    check($sdk->verifySolution(new VerifySolutionOptions(payload: $payload, algorithm: new Pbkdf2()))->verified,
        'real SDK confirms valid fixture before race');
    check($cache->load($key) === $form, 'issued challenge visible in shared storage');
    check($challenge->parameters->expiresAt > time() + 5, 'challenge has enough remaining validity');
    $results = runRace($directory, $secret, $payload->toBase64(), $form);
    echo 'Worker results: ' . json_encode($results, JSON_THROW_ON_ERROR) . "\n";
    check(count(glob($directory . '/contended-*')) === 1, 'actual lock contention observed');
    check(count(glob($directory . '/acquired-*')) === 2, 'both processes entered the serialized critical section');
    check(count(array_filter($results)) === 1, 'exactly one concurrent validation accepted');
    check(count(glob($directory . '/consumed-*')) === 1, 'exactly one confirmed removal');
    $winner = array_key_first(array_filter($results));
    check(is_file($directory . '/consumed-' . $winner), 'accepting process is the consuming process');
    check($cache->load($key) === false, 'challenge no longer exists in shared storage');
    echo "OK: $checks concurrency checks (real SDK, two processes, filesystem fixture; not native Magento or multi-node).\n";
}
