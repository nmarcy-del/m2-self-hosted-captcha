<?php

declare(strict_types=1);

// CLI fixture only. Control the module's namespaced time() for deterministic
// window rollover tests. Never load these doubles in Magento.
namespace Del001\SelfHostedCaptcha\Model {
    function time(): int { return \RateLimitTestClock::$now; }
}
namespace {
    if (PHP_SAPI !== 'cli') { exit(2); }
    error_reporting(E_ALL);
    set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $level)) { return false; }
        throw new \ErrorException($message, 0, $level, $file, $line);
    });
    require __DIR__ . '/security-contract-doubles.php';
    $root = dirname(__DIR__, 2);
    foreach (['SecretProvider', 'ChallengeGenerator', 'ChallengeValidator', 'ChallengeFormRegistry', 'IssuanceLimiter'] as $class) {
        require $root . '/Model/' . $class . '.php';
    }
    require $root . '/Controller/Challenge/Index.php';

    use AltchaOrg\Altcha\Altcha;
    use Del001\SelfHostedCaptcha\Controller\Challenge\Index;
    use Del001\SelfHostedCaptcha\Model\ChallengeFormRegistry;
    use Del001\SelfHostedCaptcha\Model\ChallengeGenerator;
    use Del001\SelfHostedCaptcha\Model\ChallengeValidator;
    use Del001\SelfHostedCaptcha\Model\IssuanceLimiter;
    use Del001\SelfHostedCaptcha\Model\SecretProvider;
    use Magento\Framework\App\CacheInterface;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\App\DeploymentConfig;
    use Magento\Framework\App\Request\Http;
    use Magento\Framework\Controller\Result\JsonFactory;
    use Magento\Framework\Lock\LockManagerInterface;

    final class RateLimitTestClock { public static int $now = 1800000010; }
    final class BudgetCache implements CacheInterface {
        public array $values = [];
        public int $reads = 0;
        public int $writes = 0;
        public int $ttl = 0;
        public bool $failWrite = false;
        public bool $throwWrite = false;
        public bool $throwRead = false;
        public ?int $throwAtRead = null;
        public function getFrontend() { return null; }
        public function load($identifier) {
            ++$this->reads;
            if ($this->throwRead || $this->reads === $this->throwAtRead) { throw new RuntimeException('read failed'); }
            return $this->values[$identifier] ?? false;
        }
        public function save($data, $identifier, $tags = [], $lifeTime = null) {
            ++$this->writes;
            if ($this->throwWrite) { throw new RuntimeException('write failed'); }
            if ($this->failWrite) { return false; }
            $this->values[$identifier] = $data;
            $this->ttl = $lifeTime;
            return true;
        }
        public function remove($identifier) { unset($this->values[$identifier]); return true; }
        public function clean($tags = []) { $this->values = []; return true; }
    }
    final class BudgetLock implements LockManagerInterface {
        public bool $held = false;
        public bool $busy = false;
        public bool $throwLock = false;
        public bool $failUnlock = false;
        public bool $throwUnlock = false;
        public int $locks = 0;
        public int $unlocks = 0;
        public ?int $timeout = null;
        public array $names = [];
        public function lock(string $name, int $timeout = -1): bool {
            ++$this->locks;
            $this->timeout = $timeout;
            $this->names[] = $name;
            if ($this->throwLock) { throw new RuntimeException('lock failed'); }
            if ($this->busy || $this->held) { return false; }
            return $this->held = true;
        }
        public function unlock(string $name): bool {
            ++$this->unlocks;
            $this->held = false;
            if ($this->throwUnlock) { throw new RuntimeException('unlock failed'); }
            return !$this->failUnlock;
        }
        public function isLocked(string $name): bool { return $this->held; }
    }
    final class FormConfig implements ScopeConfigInterface {
        public bool $fail = false;
        public array $forms = [
            'captcha/frontend/areas' => ['user_login' => ['label' => 'Login'], 'custom_form' => ['label' => 'Custom']],
            'captcha/backend/areas' => ['backend_login' => ['label' => 'Admin login']],
        ];
        public function getValue($path = null, $scopeType = 'default', $scopeCode = null) {
            if ($this->fail) { throw new RuntimeException('config failed'); }
            if ($scopeType !== 'default') { throw new RuntimeException('Unexpected scope'); }
            return $this->forms[$path] ?? null;
        }
        public function isSetFlag($path, $scopeType = 'default', $scopeCode = null) { return false; }
    }
    final class BudgetLogger implements \Psr\Log\LoggerInterface {
        public int $errors = 0;
        public function error($message, array $context = []) { ++$this->errors; }
    }
    $checks = 0;
    function check(bool $condition, string $label): void {
        global $checks;
        if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
        ++$checks;
        echo 'PASS: ' . $label . "\n";
    }
    function rejected(callable $call, string $label): void {
        $failed = false;
        try { $call(); } catch (Throwable) { $failed = true; }
        check($failed, $label);
    }
    function retry(int $delay): bool { return $delay > 0 && $delay <= 60; }
    function newLimiter(SecretProvider $secret, int $client = 2, int $global = 4): array {
        $cache = new BudgetCache();
        $lock = new BudgetLock();
        return [new IssuanceLimiter($cache, $lock, $secret, $client, $global), $cache, $lock];
    }

    $secret = new SecretProvider(new DeploymentConfig());
    [$limiter, $cache, $lock] = newLimiter($secret);
    check($limiter->reserve('192.0.2.1') === 0, 'first client reservation succeeds');
    check($limiter->reserve('::ffff:192.0.2.1') === 0, 'mapped IPv6 shares IPv4 identity');
    $writes = $cache->writes;
    check(retry($limiter->reserve('192.0.2.1')) && $cache->writes === $writes, 'per-client limit rejects without writing');
    check($limiter->reserve('2001:db8:1:2::1') === 0, 'IPv6 client reservation succeeds');
    check($limiter->reserve('2001:0db8:0001:0002::abcd') === 0, 'IPv6 addresses in one /64 share quota');
    check(retry($limiter->reserve('2001:db8:1:3::1')), 'global cap rejects a new client');
    $state = json_decode((string) reset($cache->values), true, 8, JSON_THROW_ON_ERROR);
    check(count($cache->values) === 1 && count($state['clients']) === 2 && $state['total'] === 4, 'one bounded shared state record');
    check($cache->ttl === 65 && count(array_unique($lock->names)) === 1 && $lock->timeout === 0, 'bounded TTL and nonblocking fixed lock');
    check(!str_contains((string) reset($cache->values), '192.0.2.') && !str_contains((string) reset($cache->values), '2001:'), 'no raw address stored');
    check($secret->getIssuanceClientKey('v4:example') !== $secret->getSignatureSecret('v4:example'), 'issuance HMAC context separate from signatures');
    RateLimitTestClock::$now += 60;
    check($limiter->reserve('192.0.2.1') === 0, 'new fixed window resets counts');
    $state = json_decode((string) reset($cache->values), true, 8, JSON_THROW_ON_ERROR);
    check($state['total'] === 1 && count($state['clients']) === 1, 'window rollover discards previous clients');
    foreach (['', 'not-an-ip', '192.0.2.1,192.0.2.2', '192.0.2.1:80'] as $i => $bad) {
        $locks = $lock->locks;
        rejected(fn() => $limiter->reserve($bad), "invalid address $i rejected");
        check($lock->locks === $locks, "invalid address $i creates no lock");
    }
    foreach ([[0, 4], [5, 4], [1, 2001]] as [$client, $global]) {
        rejected(fn() => newLimiter($secret, $client, $global), "invalid configuration $client/$global rejected");
    }
    [$limiter, $cache, $lock] = newLimiter($secret);
    $lock->busy = true;
    check($limiter->reserve('192.0.2.1') === 1 && $cache->reads === 0 && $cache->writes === 0 && $lock->unlocks === 0, 'contended lock refuses issuance without storage work');
    $lock->busy = false;
    $lock->throwLock = true;
    rejected(fn() => $limiter->reserve('192.0.2.1'), 'lock exception rejects reservation');
    $lock->throwLock = false;
    foreach (['throwRead', 'failWrite', 'throwWrite'] as $failure) {
        $cache->$failure = true;
        rejected(fn() => $limiter->reserve('192.0.2.1'), "storage $failure rejects reservation");
        check(!$lock->held, "storage $failure releases lock");
        $cache->$failure = false;
    }
    $lock->failUnlock = true;
    rejected(fn() => $limiter->reserve('192.0.2.1'), 'unlock returning false rejects reservation');
    $lock->failUnlock = false;
    $lock->throwUnlock = true;
    rejected(fn() => $limiter->reserve('192.0.2.1'), 'unlock exception rejects reservation');
    $lock->throwUnlock = false;
    $key = array_key_first($cache->values);
    $window = intdiv(RateLimitTestClock::$now, 60);
    foreach (['{', str_repeat('x', 200001), json_encode(['window' => $window + 1, 'total' => 0, 'clients' => []]),
        json_encode(['window' => $window, 'total' => -1, 'clients' => []]),
        json_encode(['window' => $window, 'total' => 2, 'clients' => []]),
        json_encode(['window' => $window, 'total' => 1, 'clients' => ['raw-address' => 1]])] as $i => $bad) {
        $cache->values[$key] = $bad;
        rejected(fn() => $limiter->reserve('192.0.2.2'), "corrupt budget $i rejected");
        check(!$lock->held, "corrupt budget $i releases lock");
    }

    $config = new FormConfig();
    $registry = new ChallengeFormRegistry($config);
    check($registry->isKnown('user_login') && $registry->isKnown('backend_login'), 'native frontend and backend registries recognized');
    check($registry->isKnown('custom_form'), 'declared extension form recognized');
    check(!$registry->isKnown('unknown_form') && !$registry->isKnown('bad/form'), 'undeclared and malformed identifiers rejected');
    [$limiter, $budget, $lock] = newLimiter($secret);
    $challenges = new BudgetCache();
    $request = new Http(true, 'unknown_form');
    $logger = new BudgetLogger();
    $controller = new Index($request, new JsonFactory(), new ChallengeGenerator($secret, $challenges), $logger, $registry, $limiter);
    $before = Altcha::$createCalls;
    $response = $controller->execute();
    check($response->status === 400 && $budget->writes === 0 && Altcha::$createCalls === $before, 'unknown form rejected before quota and SDK');
    foreach (['sales_rule_coupon_request', 'payment_processing_request', 'payment_saving_request'] as $imageForm) {
        $config->forms['captcha/frontend/areas'][$imageForm] = ['label' => 'Native image'];
        $request->parameter = $imageForm;
        $response = $controller->execute();
        check($registry->isKnown($imageForm) && $response->status === 400 && $budget->writes === 0
            && Altcha::$createCalls === $before, "native-only $imageForm rejected before ALTCHA quota and SDK");
    }
    $request->parameter = 'user_login';
    check($controller->execute()->status === 200, 'known frontend form issues challenge');
    $request->parameter = 'backend_login';
    check($controller->execute()->status === 200, 'known backend form shares issuance budget');
    $request->parameter = 'custom_form';
    $request->server = ['HTTP_X_FORWARDED_FOR' => '192.0.2.99', 'HTTP_X_REAL_IP' => '192.0.2.99'];
    $before = Altcha::$createCalls;
    $response = $controller->execute();
    check($response->status === 429 && Altcha::$createCalls === $before && retry((int) $response->headers['Retry-After']), '429 before SDK, changing form or forwarded headers cannot reset quota');
    check(str_contains($response->headers['Cache-Control'], 'no-store') && $logger->errors === 0, '429 is noncacheable without per-rejection error log');
    $request->address = '192.0.2.20';
    $challenges->failWrite = true;
    check($controller->execute()->status === 500, 'generation failure remains a controlled 500');
    $state = json_decode((string) reset($budget->values), true, 8, JSON_THROW_ON_ERROR);
    check($state['total'] === 3, 'failed generation still consumes issuance reservation');
    $challenges->failWrite = false;
    $budget->failWrite = true;
    $before = Altcha::$createCalls;
    $response = $controller->execute();
    check($response->status === 503 && Altcha::$createCalls === $before && isset($response->headers['Retry-After']), 'budget write failure returns 503 before SDK');
    $budget->failWrite = false;
    $request->address = null;
    $response = $controller->execute();
    check($response->status === 503 && Altcha::$createCalls === $before && str_contains($response->headers['Cache-Control'], 'no-store'), 'missing server address fails closed and cannot be cached');
    $request->address = '192.0.2.21';
    $config->fail = true;
    check($controller->execute()->status === 503 && Altcha::$createCalls === $before, 'form registry failure rejects issuance');
    $config->fail = false;

    $challengeCache = new BudgetCache();
    $validationLock = new BudgetLock();
    $validator = new ChallengeValidator($secret, $challengeCache, $validationLock);
    $form = 'user_login';
    $challenge = (new ChallengeGenerator($secret, $challengeCache))->generate($form);
    $encode = static fn(array $ch): string => base64_encode(json_encode(['challenge' => $ch, 'solution' => ['test' => true]], JSON_THROW_ON_ERROR));
    $unknown = $challenge;
    $unknown['signature'] = 'unknown-signature';
    $before = Altcha::$verifyCalls;
    check(!$validator->validate($encode($unknown), $form) && $validationLock->locks === 0 && Altcha::$verifyCalls === $before, 'unknown signatures allocate no lock and invoke no SDK');
    $challengeCache->throwAtRead = $challengeCache->reads + 2;
    check(!$validator->validate($encode($challenge), $form) && $validationLock->locks === 1 && $validationLock->unlocks === 1 && !$validationLock->held, 'cache failure on second read fails closed and releases lock');
    $challengeCache->throwAtRead = null;
    check($validator->validate($encode($challenge), $form) && $challengeCache->values === [], 'valid solution still consumed under lock');
    $locks = $validationLock->locks;
    check(!$validator->validate($encode($challenge), $form) && $validationLock->locks === $locks, 'consumed challenge rejected before locking');
    echo "OK: $checks abuse-protection checks (isolated doubles; not native Magento or load qualification).\n";
}
