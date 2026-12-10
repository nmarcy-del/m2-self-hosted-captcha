<?php

declare(strict_types=1);

// CLI-only. Magento storage/configuration doubles, but real upstream ALTCHA.
// Do not load these definitions in a Magento process.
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
    use AltchaOrg\Altcha\CreateChallengeOptions;
    use AltchaOrg\Altcha\Payload;
    use AltchaOrg\Altcha\SolveChallengeOptions;
    use AltchaOrg\Altcha\VerifySolutionOptions;
    use Composer\InstalledVersions;
    use Del001\SelfHostedCaptcha\Model\ChallengeGenerator;
    use Del001\SelfHostedCaptcha\Model\ChallengeValidator;
    use Del001\SelfHostedCaptcha\Model\SecretProvider;
    use Magento\Framework\App\CacheInterface;
    use Magento\Framework\App\DeploymentConfig;
    use Magento\Framework\Lock\LockManagerInterface;

    if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_file($argv[1])) {
        fwrite(STDERR, "Usage: php sdk-contract.php /isolated/project/vendor/autoload.php\n");
        exit(2);
    }
    // Treat warnings as test failures rather than accepting a false PASS.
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
    echo 'PHP: ' . PHP_VERSION . "\nALTCHA: 2.4.0 (verified source reference and Altcha.php blob)\n";

    $root = dirname(__DIR__, 2);
    foreach (['SecretProvider', 'ChallengeGenerator', 'ChallengeValidator'] as $class) {
        require $root . '/Model/' . $class . '.php';
    }
    final class LocalCache implements CacheInterface {
        public array $values = [];
        public function getFrontend() { return null; }
        public function load($identifier) { return $this->values[$identifier] ?? false; }
        public function save($data, $identifier, $tags = [], $lifeTime = null) {
            $this->values[$identifier] = $data;
            return true;
        }
        public function remove($identifier) {
            if (!array_key_exists($identifier, $this->values)) { return false; }
            unset($this->values[$identifier]);
            return true;
        }
        public function clean($tags = []) { $this->values = []; return true; }
    }
    final class LocalLock implements LockManagerInterface {
        private array $held = [];
        public function lock(string $name, int $timeout = -1): bool {
            if (isset($this->held[$name])) { return false; }
            return $this->held[$name] = true;
        }
        public function unlock(string $name): bool {
            if (!isset($this->held[$name])) { return false; }
            unset($this->held[$name]);
            return true;
        }
        public function isLocked(string $name): bool { return isset($this->held[$name]); }
    }
    $checks = 0;
    function check(bool $condition, string $label): void {
        global $checks;
        if (!$condition) { throw new \RuntimeException('FAIL: ' . $label); }
        ++$checks;
        echo 'PASS: ' . $label . "\n";
    }
    function encodePayload(array $payload): string {
        return base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));
    }
    function cacheKey(string $signature): string {
        return 'del001_altcha_' . substr(hash('sha256', $signature), 0, 40);
    }
    function solve(Altcha $sdk, Challenge $challenge): Payload {
        $solution = $sdk->solveChallenge(new SolveChallengeOptions(
            challenge: $challenge,
            algorithm: new Pbkdf2(),
            timeout: 90.0
        ));
        if ($solution === null) {
            throw new \RuntimeException('Local fixture solving timed out; no validation result.');
        }
        return new Payload($challenge, $solution);
    }

    // The root key is generated for this process. No installation secret is used.
    $secret = new SecretProvider(new DeploymentConfig(bin2hex(random_bytes(32))));
    $otherSecret = new SecretProvider(new DeploymentConfig(bin2hex(random_bytes(32))));
    $cache = new LocalCache();
    $lock = new LocalLock();
    $generator = new ChallengeGenerator($secret, $cache);
    $validator = new ChallengeValidator($secret, $cache, $lock);
    $form = 'user_login';
    $algorithm = new Pbkdf2();
    $sdk = new Altcha(
        hmacSignatureSecret: $secret->getSignatureSecret($form),
        hmacKeySignatureSecret: $secret->getKeySignatureSecret($form)
    );
    $issued = $generator->generate($form);
    $challenge = Challenge::fromArray($issued);
    $key = cacheKey($issued['signature']);
    check($challenge->parameters->algorithm === 'PBKDF2/SHA-256', 'actual generator uses PBKDF2/SHA-256');
    check($challenge->parameters->cost === 5000, 'actual generator preserves cost');
    check($challenge->parameters->expiresAt >= time() + 115 && $challenge->parameters->expiresAt <= time() + 120,
        'actual challenge expires in approximately 120 seconds');
    check($cache->load($key) === $form, 'actual signature recorded for expected form');
    echo "Solving one locally issued challenge with the real SDK...\n";
    $payload = solve($sdk, $challenge);
    check($sdk->verifySolution(new VerifySolutionOptions(payload: $payload, algorithm: $algorithm))->verified,
        'real SDK solves and verifies actual module challenge');
    $data = $payload->toArray();
    $wire = $payload->toBase64();
    check(!$validator->validate($wire, 'other_form'), 'wrong native form rejected');
    check(!(new ChallengeValidator($otherSecret, $cache, $lock))->validate($wire, $form),
        'different root key rejected');
    foreach (['cost', 'salt', 'nonce', 'keyPrefix', 'keySignature', 'expiresAt', 'algorithm'] as $field) {
        $bad = $data;
        $old = $bad['challenge']['parameters'][$field];
        $bad['challenge']['parameters'][$field] = is_int($old) ? $old + 1 : 'invalid';
        check(!$validator->validate(encodePayload($bad), $form), 'tampered signed parameter rejected: ' . $field);
    }
    $bad = $data;
    unset($bad['challenge']['signature']);
    check(!$validator->validate(encodePayload($bad), $form), 'missing signature rejected');
    $bad = $data;
    $derived = $bad['solution']['derivedKey'];
    $bad['solution']['derivedKey'] = ($derived[0] === '0' ? '1' : '0') . substr($derived, 1);
    check(!$validator->validate(encodePayload($bad), $form), 'incorrect derived key rejected');
    $bad = $data;
    unset($bad['solution']);
    check(!$validator->validate(encodePayload($bad), $form), 'missing solution rejected');
    check($cache->load($key) === $form, 'invalid submissions preserve original issued challenge');
    check($validator->validate($wire, $form), 'actual valid solution accepted by module');
    check($cache->load($key) === false, 'valid solution consumed');
    check(!$validator->validate($wire, $form), 'sequential replay rejected');

    // Signed, already-expired fixture. Inject only its test cache entry, to
    // exercise SDK expiration independent of the cache's own expiry behavior.
    $expired = $sdk->createChallenge(new CreateChallengeOptions(
        algorithm: $algorithm, cost: 1, counter: 1,
        data: ['formId' => $form], expiresAt: time() - 1
    ));
    $expiredPayload = solve($sdk, $expired);
    $expiredKey = cacheKey($expired->signature);
    $cache->save($form, $expiredKey);
    $expiration = $sdk->verifySolution(new VerifySolutionOptions(payload: $expiredPayload, algorithm: $algorithm));
    check(!$expiration->verified && $expiration->expired, 'real SDK rejects authentic expired challenge');
    check(!$validator->validate($expiredPayload->toBase64(), $form), 'module rejects authentic expired challenge');
    check($cache->load($expiredKey) === $form, 'expired challenge is not consumed as success');
    echo "OK: $checks real SDK checks (isolated Magento doubles; no browser or concurrency qualification).\n";
}
