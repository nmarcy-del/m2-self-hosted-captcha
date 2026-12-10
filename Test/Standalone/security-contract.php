<?php

declare(strict_types=1);

// Run with CLI PHP only, without the Magento or ALTCHA autoloaders.
require __DIR__ . '/security-contract-doubles.php';
$root = dirname(__DIR__, 2);
foreach (['Model/SecretProvider', 'Model/ChallengeGenerator', 'Model/ChallengeValidator',
    'Model/InsecureContextBypass', 'Model/GoogleRecaptchaPriority', 'Model/ChallengeFormRegistry', 'Model/NativeCaptchaCompatibility', 'Model/IssuanceLimiter', 'Block/Captcha', 'Model/AltchaModel', 'Controller/Challenge/Index'] as $file) {
    require $root . '/' . $file . '.php';
}

use AltchaOrg\Altcha\Altcha;
use Del001\SelfHostedCaptcha\Block\Captcha;
use Del001\SelfHostedCaptcha\Controller\Challenge\Index;
use Del001\SelfHostedCaptcha\Model\AltchaModel;
use Del001\SelfHostedCaptcha\Model\ChallengeGenerator;
use Del001\SelfHostedCaptcha\Model\ChallengeValidator;
use Del001\SelfHostedCaptcha\Model\InsecureContextBypass;
use Del001\SelfHostedCaptcha\Model\SecretProvider;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\Lock\LockManagerInterface;

final class TestCache implements CacheInterface
{
    public array $values = [];
    public int $ttl = 0;
    public bool $saveResult = true;
    public bool $removeResult = true;
    public bool $throwSave = false;
    public bool $throwLoad = false;
    public bool $throwRemove = false;
    public function getFrontend() { return null; }
    public function load($identifier) {
        if ($this->throwLoad) { throw new RuntimeException('load failed'); }
        return $this->values[$identifier] ?? false;
    }
    public function save($data, $identifier, $tags = [], $lifeTime = null) {
        if ($this->throwSave) { throw new RuntimeException('save failed'); }
        if (!$this->saveResult) { return false; }
        $this->values[$identifier] = $data;
        $this->ttl = $lifeTime;
        return true;
    }
    public function remove($identifier) {
        if ($this->throwRemove) { throw new RuntimeException('remove failed'); }
        if (!$this->removeResult) { return false; }
        unset($this->values[$identifier]);
        return true;
    }
    public function clean($tags = []) { $this->values = []; return true; }
}
final class TestLock implements LockManagerInterface
{
    public bool $held = false;
    public bool $allowLock = true;
    public bool $allowUnlock = true;
    public bool $throwLock = false;
    public bool $throwUnlock = false;
    public int $locks = 0;
    public int $unlocks = 0;
    public function lock(string $name, int $timeout = -1): bool {
        ++$this->locks;
        if ($this->throwLock) { throw new RuntimeException('lock failed'); }
        if (!$this->allowLock || $this->held) { return false; }
        return $this->held = true;
    }
    public function unlock(string $name): bool {
        ++$this->unlocks;
        $this->held = false;
        if ($this->throwUnlock) { throw new RuntimeException('unlock failed'); }
        return $this->allowUnlock;
    }
    public function isLocked(string $name): bool { return $this->held; }
}
final class TestConfig implements ScopeConfigInterface
{
    public mixed $enabled = '0';
    public bool $fail = false;
    public function getValue($path = null, $scopeType = 'default', $scopeCode = null) {
        if ($path === \Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility::REPLACE_NATIVE_PATH) {
            return '1';
        }
        if ($path === InsecureContextBypass::XML_PATH) {
            if ($this->fail) { throw new RuntimeException('config failed'); }
            return $this->enabled;
        }
        return $path === 'captcha/frontend/areas' ? ['user_login' => ['label' => 'Login']] : null;
    }
    public function isSetFlag($path, $scopeType = 'default', $scopeCode = null) {
        return (bool) $this->getValue($path, $scopeType, $scopeCode);
    }
}
final class TestLogger implements \Psr\Log\LoggerInterface
{
    public int $errors = 0;
    public function error($message, array $context = []) { ++$this->errors; }
}

$checks = 0;
function check(bool $condition, string $label): void {
    global $checks;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
    ++$checks;
    echo "PASS: $label\n";
}
function expectFailure(callable $action, string $label): void {
    $thrown = false;
    try { $action(); } catch (RuntimeException) { $thrown = true; }
    check($thrown, $label);
}
function payload(array $challenge): string {
    return base64_encode(json_encode(['challenge' => $challenge, 'solution' => ['test' => true]], JSON_THROW_ON_ERROR));
}

$deployment = new DeploymentConfig();
$secret = new SecretProvider($deployment);
$form = 'user_login';
$cache = new TestCache();
$lock = new TestLock();
$generator = new ChallengeGenerator($secret, $cache);
$validator = new ChallengeValidator($secret, $cache, $lock);
check($secret->getSignatureSecret($form) !== $secret->getKeySignatureSecret($form), 'separate HMAC contexts');
check($secret->getSignatureSecret($form) !== $secret->getSignatureSecret('other'), 'form-specific HMAC contexts');
$deployment->key = '';
expectFailure(fn() => $secret->getSignatureSecret($form), 'missing root key rejected');
$deployment->key = 'test-only-key';

$cache->saveResult = false;
expectFailure(fn() => $generator->generate($form), 'cache save returning false rejects issuance');
$cache->saveResult = true;
$cache->throwSave = true;
expectFailure(fn() => $generator->generate($form), 'cache save exception rejects issuance');
$cache->throwSave = false;
Altcha::$unsigned = true;
expectFailure(fn() => $generator->generate($form), 'unsigned challenge rejected');
Altcha::$unsigned = false;
$challenge = $generator->generate($form);
$valid = payload($challenge);
check($cache->ttl === 150 && array_values($cache->values) === [$form], 'issued challenge stored with expected form and TTL');

foreach (['', str_repeat('x', 32769), '!invalid!', base64_encode('{'), base64_encode('null'), base64_encode('[]'), payload([])] as $i => $bad) {
    check(!$validator->validate($bad, $form), "malformed payload $i rejected");
}
check(!$validator->validate($valid, 'other'), 'wrong form rejected');
$unknown = $challenge;
$unknown['signature'] = 'not-issued';
$before = Altcha::$verifyCalls;
check(!$validator->validate(payload($unknown), $form) && Altcha::$verifyCalls === $before, 'unissued signature rejected before SDK verification');
$lock->allowLock = false;
check(!$validator->validate($valid, $form), 'lock unavailable rejects validation');
$lock->allowLock = true;
$lock->throwLock = true;
check(!$validator->validate($valid, $form), 'lock exception rejects validation');
$lock->throwLock = false;
$cache->throwLoad = true;
check(!$validator->validate($valid, $form) && !$lock->held, 'cache load exception rejects without holding lock');
$cache->throwLoad = false;
Altcha::$verified = false;
check(!$validator->validate($valid, $form) && count($cache->values) === 1, 'SDK rejection does not consume token');
Altcha::$verified = true;
Altcha::$expired = true;
check(!$validator->validate($valid, $form), 'SDK expiration rejected');
Altcha::$expired = false;
Altcha::$fail = true;
check(!$validator->validate($valid, $form) && !$lock->held, 'SDK exception rejects and releases lock');
Altcha::$fail = false;
$cache->removeResult = false;
check(!$validator->validate($valid, $form) && count($cache->values) === 1, 'cache removal returning false rejects validation');
$cache->removeResult = true;
$cache->throwRemove = true;
check(!$validator->validate($valid, $form) && !$lock->held, 'cache removal exception rejects and releases lock');
$cache->throwRemove = false;
check($validator->validate($valid, $form) && $cache->values === [] && !$lock->held, 'valid SDK outcome consumed under lock');
$before = Altcha::$verifyCalls;
check(!$validator->validate($valid, $form) && Altcha::$verifyCalls === $before, 'sequential replay rejected before SDK verification');
$generator->generate($form);
$lock->allowUnlock = false;
check(!$validator->validate($valid, $form) && $cache->values === [], 'unlock failure rejects even after consumption');
$lock->allowUnlock = true;
$generator->generate($form);
$lock->throwUnlock = true;
check(!$validator->validate($valid, $form), 'unlock exception rejects');
$lock->throwUnlock = false;

$config = new TestConfig();
$request = new Http(false);
$state = new State();
$bypass = new InsecureContextBypass($config, $request, $state);
foreach ([State::MODE_DEFAULT, State::MODE_PRODUCTION, State::MODE_DEVELOPER] as $mode) {
    $state->mode = $mode;
    foreach ([false, true] as $enabled) {
        $config->enabled = $enabled ? '1' : '0';
        foreach ([false, true] as $secure) {
            $request->secure = $secure;
            $expected = $mode === State::MODE_DEVELOPER && $enabled && !$secure;
            check($bypass->isAllowed() === $expected, "bypass mode=$mode enabled=" . (int) $enabled . ' HTTPS=' . (int) $secure);
        }
    }
}
$request->secure = false;
foreach ([null, '', 'false', 'true', '01', '1 ', 2, true, ['1']] as $invalid) {
    $config->enabled = $invalid;
    check(!$bypass->isAllowed(), 'invalid stored bypass value rejected: ' . var_export($invalid, true));
}
$config->enabled = 1;
check($bypass->isAllowed(), 'integer one enables developer HTTP bypass');
foreach ([$config, $request, $state] as $dependency) {
    $dependency->fail = true;
    check(!$bypass->isAllowed(), 'bypass dependency failure rejects bypass: ' . get_class($dependency));
    $dependency->fail = false;
}
$session = new class implements \Magento\Framework\Session\SessionManagerInterface {};
$helper = new \Magento\Captcha\Helper\Data();
$priority = new \Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority(
    $config, new \Magento\Framework\Module\Manager(),
    new class implements \Magento\Framework\Event\ConfigInterface {
        public function getObservers($eventName) { return []; }
    }, $state, $request,
    new class implements \Magento\Framework\ObjectManagerInterface {
        public function get($type) { throw new RuntimeException('Google must remain optional'); }
    }
);
$compatibility = new \Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility($state, $request,
    new \Del001\SelfHostedCaptcha\Model\ChallengeFormRegistry($config), $config);
$model = new AltchaModel($session, $helper, new \Magento\Captcha\Model\ResourceModel\LogFactory(), $form, $validator, $bypass, $priority, $compatibility);
$block = new Captcha(new \Magento\Framework\View\Element\Template\Context(), $helper, new class implements \Magento\Store\Model\StoreManagerInterface {}, $bypass, $priority);
$store = new class {
    public int $id = 1;
    public string $link = 'https://shop.example.invalid/shop/index.php/fr/';
    public function getId(): int { return $this->id; }
    public function getBaseUrl(string $type): string
    {
        if ($type !== \Magento\Framework\UrlInterface::URL_TYPE_LINK) {
            throw new RuntimeException('CAPTCHA must use the store link base');
        }
        return $this->link;
    }
};
$stores = new class($store) implements \Magento\Store\Model\StoreManagerInterface {
    public function __construct(private object $store) {}
    public function getStore(): object { return $this->store; }
    public function getDefaultStoreView(): object
    {
        $default = clone $this->store;
        $default->link = 'https://shop.example.invalid/shop/';
        return $default;
    }
};
$routeBlock = new Captcha(new \Magento\Framework\View\Element\Template\Context(), $helper, $stores, $bypass, $priority, ['form_id' => 'user_login']);
check($routeBlock->getChallengeUrl() === '/shop/index.php/fr/del001_captcha/challenge/index/?form_id=user_login',
    'store subdirectory, entry point and view code retained');
$store->id = 0;
$routeBlock = new Captcha(new \Magento\Framework\View\Element\Template\Context(), $helper, $stores, $bypass, $priority, ['form_id' => 'backend_login']);
check($routeBlock->getChallengeUrl() === '/shop/del001_captcha/challenge/index/?form_id=backend_login',
    'admin challenge targets the default storefront on the current origin');
check($model->isCorrect('') && $block->toHtml() === '', 'rendering and validation share development bypass');
$state->mode = State::MODE_PRODUCTION;
check(!$model->isCorrect('') && $block->toHtml() === 'native captcha rendering', 'production always renders and validates');
check(!$model->isCorrect([]) && !$model->isCorrect(null), 'non-string submitted CAPTCHA rejected');
$generator->generate($form);
check($model->isCorrect($valid), 'native model delegates valid string to validator');

$logger = new TestLogger();
$controller = new Index($request, new \Magento\Framework\Controller\Result\JsonFactory(), $generator, $logger,
    new \Del001\SelfHostedCaptcha\Model\ChallengeFormRegistry($config),
    new \Del001\SelfHostedCaptcha\Model\IssuanceLimiter(new TestCache(), new TestLock(), $secret));
foreach ([[], ['a'], 123, null, '', str_repeat('a', 129), 'invalid/form'] as $i => $raw) {
    $request->parameter = $raw;
    $before = Altcha::$createCalls;
    $response = $controller->execute();
    check($response->status === 400 && Altcha::$createCalls === $before, "invalid form parameter $i rejected before issuance");
}
$request->parameter = $form;
$cache->saveResult = false;
$response = $controller->execute();
check($response->status === 500 && $logger->errors === 1, 'issuance failure returns controlled 500');
check(str_contains($response->headers['Cache-Control'], 'no-store'), 'failure response prevents caching');
$cache->saveResult = true;
$response = $controller->execute();
check($response->status === 200 && $response->data['signature'] === $challenge['signature'], 'normal issuance returns JSON');
check(str_contains($response->headers['Cache-Control'], 'no-store'), 'success response prevents caching');
echo "OK: $checks isolated contract checks (test doubles; no real SDK, Magento or concurrency validation).\n";
