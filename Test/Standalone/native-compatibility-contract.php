<?php

declare(strict_types=1);

// Isolated contract of algorithm selection. No native image generation, live Magento or Google.
namespace Magento\ReCaptchaUi\Model {
    interface IsCaptchaEnabledInterface { public function isCaptchaEnabledFor(string $key): bool; }
}
namespace Magento\ReCaptchaCustomer\Observer { class LoginObserver {} class AjaxLoginObserver {} }
namespace {
    require __DIR__ . '/security-contract-doubles.php';
    $root = dirname(__DIR__, 2);
    foreach (['Model/InsecureContextBypass', 'Model/ChallengeValidator', 'Model/GoogleRecaptchaPriority',
        'Model/ChallengeFormRegistry', 'Model/NativeCaptchaCompatibility', 'Model/AltchaModel',
        'Block/Captcha', 'Plugin/CheckoutConfigContext', 'Plugin/NativeRefreshContext', 'Plugin/CustomerDataContext'] as $file) {
        require $root . '/' . $file . '.php';
    }

    use Del001\SelfHostedCaptcha\Block\Captcha as AltchaBlock;
    use Del001\SelfHostedCaptcha\Model\AltchaModel;
    use Del001\SelfHostedCaptcha\Model\ChallengeFormRegistry;
    use Del001\SelfHostedCaptcha\Model\ChallengeValidator;
    use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
    use Del001\SelfHostedCaptcha\Model\InsecureContextBypass;
    use Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility;
    use Del001\SelfHostedCaptcha\Plugin\CheckoutConfigContext;
    use Del001\SelfHostedCaptcha\Plugin\CustomerDataContext;
    use Del001\SelfHostedCaptcha\Plugin\NativeRefreshContext;
    use Magento\Captcha\Block\Captcha\DefaultCaptcha;
    use Magento\Captcha\Controller\Refresh\Index;
    use Magento\Captcha\CustomerData\Captcha as CustomerData;
    use Magento\Captcha\Helper\Data;
    use Magento\Captcha\Model\Checkout\ConfigProvider;
    use Magento\Captcha\Model\ResourceModel\LogFactory;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\App\Request\Http;
    use Magento\Framework\App\State;
    use Magento\Framework\Event\ConfigInterface;
    use Magento\Framework\Module\Manager;
    use Magento\Framework\ObjectManagerInterface;
    use Magento\Framework\Session\SessionManagerInterface;
    use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;

    final class CompatibilityConfig implements ScopeConfigInterface {
        public bool $google = false;
        public bool $bypass = false;
        public string $replace = '1';
        public bool $fail = false;
        public array $frontend = ['user_login' => ['label' => 'Login'], 'user_create' => ['label' => 'Registration'],
            'contact_us' => ['label' => 'Contact'], 'custom_frontend_form' => ['label' => 'Custom']];
        public function getValue($path = null, $scopeType = 'default', $scopeCode = null) {
            if ($this->fail) { throw new RuntimeException('config unavailable'); }
            return match ($path) {
                InsecureContextBypass::XML_PATH => $this->bypass ? '1' : '0',
                NativeCaptchaCompatibility::REPLACE_NATIVE_PATH => $this->replace,
                'captcha/frontend/areas' => $this->frontend,
                'captcha/backend/areas' => ['backend_login' => ['label' => 'Admin']],
                'recaptcha_frontend/type_for/customer_login' => $this->google ? 'recaptcha_v3' : '0',
                default => null,
            };
        }
        public function isSetFlag($path, $scopeType = 'default', $scopeCode = null) { return $this->bypass; }
    }
    final class CompatibilityValidator extends ChallengeValidator {
        public array $calls = [];
        public function __construct() {}
        public function validate(string $payload, string $formId): bool {
            $this->calls[] = [$payload, $formId];
            return $payload === 'altcha-proof';
        }
    }
    $checks = 0;
    function check(bool $condition, string $label): void {
        global $checks;
        if (!$condition) { throw new RuntimeException('FAIL: ' . $label); }
        ++$checks;
        echo 'PASS: ' . $label . "\n";
    }
    function expectException(callable $callback, string $label): void {
        $caught = false;
        try { $callback(); } catch (RuntimeException $e) { $caught = $e->getMessage() === 'sentinel'; }
        check($caught, $label);
    }

    $config = new CompatibilityConfig();
    $request = new Http(true);
    $state = new State();
    $registry = new ChallengeFormRegistry($config);
    $compatibility = new NativeCaptchaCompatibility($state, $request, $registry, $config);
    $modules = new Manager();
    foreach (['ReCaptchaUi', 'ReCaptchaValidationApi', 'ReCaptchaValidation', 'ReCaptchaFrontendUi',
        'ReCaptchaVersion3Invisible', 'ReCaptchaCustomer'] as $name) {
        $modules->enabled['Magento_' . $name] = true;
    }
    $events = new class implements ConfigInterface {
        public function getObservers($eventName) {
            return match ($eventName) {
                'controller_action_predispatch_customer_account_loginpost' => [
                    'recaptcha_on_login' => ['instance' => 'Magento\\ReCaptchaCustomer\\Observer\\LoginObserver']],
                'controller_action_predispatch_customer_ajax_login' => [
                    'recaptcha_on_ajax_login' => ['instance' => 'Magento\\ReCaptchaCustomer\\Observer\\AjaxLoginObserver']],
                default => [],
            };
        }
    };
    $objects = new class implements ObjectManagerInterface {
        public function get($type) {
            if ($type !== IsCaptchaEnabledInterface::class) { throw new RuntimeException('wrong service'); }
            return new class implements IsCaptchaEnabledInterface {
                public function isCaptchaEnabledFor(string $key): bool { return $key === 'customer_login'; }
            };
        }
    };
    $priority = new GoogleRecaptchaPriority($config, $modules, $events, $state, $request, $objects);
    $bypass = new InsecureContextBypass($config, $request, $state);
    $validator = new CompatibilityValidator();
    $session = new class implements SessionManagerInterface {};
    $helper = new Data();
    $makeModel = fn(string $form) => new AltchaModel($session, $helper, new LogFactory(), $form,
        $validator, $bypass, $priority, $compatibility);
    $checkout = new CheckoutConfigContext($priority, $compatibility);
    $refresh = new NativeRefreshContext($compatibility);
    $customerData = new CustomerDataContext($priority);
    $provider = new ConfigProvider();
    $refreshAction = new Index();
    $section = new CustomerData();

    // Preserve one algorithm per path. No fallback on an invalid token.
    foreach (['sales_rule_coupon_request', 'payment_processing_request', 'payment_saving_request'] as $form) {
        foreach (['frontend', 'webapi_rest', 'graphql'] as $area) {
            $state->area = $area;
            $model = $makeModel($form);
            $calls = count($validator->calls);
            check($model->isRequired() === true && $model->getBlockName() === DefaultCaptcha::class,
                "$form / $area retains native requirement and block");
            check($model->generate() === 'native-image' && $model->nativeGenerationCalls === 1,
                "$form / $area delegates image generation");
            check($model->isCorrect('native-image-word') && !$model->isCorrect('altcha-proof')
                && !$model->isCorrect(['invalid']) && count($validator->calls) === $calls
                && $model->nativeValidationCalls === ['native-image-word', 'altcha-proof'],
                "$form / $area uses native validation only");
            $model->nativeRequired = false;
            check($model->isRequired() === false, "$form / $area preserves disabled native policy");
        }
    }
    $state->area = 'frontend';
    $request->post = true;
    $request->action = 'customer_account_loginPost';
    $login = $makeModel('user_login');
    check($login->getBlockName() === AltchaBlock::class && $login->generate() === null && $login->nativeGenerationCalls === 0,
        'HTML login uses ALTCHA and does not generate image');
    check($login->isCorrect('altcha-proof') && !$login->isCorrect('native-image-word') && !$login->nativeValidationCalls,
        'HTML login never accepts native image fallback');
    $config->replace = '0';
    $imageLogin = $makeModel('user_login');
    check($imageLogin->isRequired() && $imageLogin->getBlockName() === DefaultCaptcha::class
        && $imageLogin->isCorrect('native-image-word') && !$imageLogin->isCorrect('altcha-proof'),
        'disabling replacement retains the native image requirement on compatible forms');
    check($compatibility->duringRefresh(fn() => !$compatibility->usesNativeRendering('undeclared_form')),
        'disabling replacement does not allow image generation for unregistered frontend refresh IDs');
    $config->replace = '1';
    $request->parameter = 'customer_ajax_login';
    $request->server = ['HTTP_X_CAPTCHA' => 'native-image-word', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    check(!$login->isCorrect('native-image-word') && !$login->nativeValidationCalls,
        'client route hint and headers cannot select native validation');
    $request->action = 'customer_ajax_login';
    $calls = count($validator->calls);
    check($login->isRequired() === true && $login->isCorrect('native-image-word') && !$login->isCorrect('altcha-proof')
        && count($validator->calls) === $calls, 'native AJAX login validates its native word only');
    $request->post = false;
    check(!$login->isCorrect('native-image-word'), 'GET is not native AJAX login validation');
    $request->post = true;
    $request->action = 'customer_ajax_login';
    $other = $makeModel('contact_us');
    check($other->isCorrect('altcha-proof') && !$other->isCorrect('native-image-word'), 'AJAX route does not change algorithm for another form');

    // API areas retain the native API contract, including newer account creation guard.
    foreach (['webapi_rest', 'webapi_soap', 'graphql'] as $area) {
        $state->area = $area;
        $registration = $makeModel('user_create');
        check($registration->isRequired() === true && $registration->isCorrect('native-image-word')
            && !$registration->isCorrect('altcha-proof'), "$area retains native account CAPTCHA, without ALTCHA fallback");
    }
    $state->area = 'adminhtml';
    $admin = $makeModel('backend_login');
    check($admin->getBlockName() === AltchaBlock::class && $admin->isCorrect('altcha-proof')
        && !$admin->isCorrect('native-image-word'), 'admin login remains ALTCHA');
    $state->area = 'frontend';
    $request->action = 'customer_account_loginpost';
    $request->post = true;
    $state->failArea = true;
    check(!$login->isCorrect('native-image-word') && $login->getBlockName() === AltchaBlock::class,
        'unknown area cannot select native fallback for HTML login');
    $state->failArea = false;
    $request->fail = true;
    check(!$login->isCorrect('native-image-word'), 'failed route resolution cannot select native fallback');
    $request->fail = false;

    // Native rendering is scoped, not selected by URL or a client flag.
    $request->post = false;
    $request->action = 'checkout_index_index';
    $login = $makeModel('user_login');
    check($login->generate() === null, 'checkout URL alone does not enable native generation');
    $result = $checkout->aroundGetConfig($provider, function () use ($login, $other, $checkout, $provider) {
        check($login->getBlockName() === DefaultCaptcha::class && $login->generate() === 'native-image',
            'checkout config explicitly generates native login image');
        check($other->getBlockName() === AltchaBlock::class && $other->generate() === null,
            'checkout config does not switch unrelated HTML form');
        check(!$login->isCorrect('native-image-word') && $login->isCorrect('altcha-proof'),
            'checkout rendering context does not select native validation');
        check($checkout->aroundGetConfig($provider, fn() => $login->generate()) === 'native-image'
            && $login->getBlockName() === DefaultCaptcha::class, 'nested checkout context restores outer context');
        return 'native-config-result';
    });
    check($result === 'native-config-result' && $login->getBlockName() === AltchaBlock::class
        && $login->generate() === null, 'checkout context restores after success');
    expectException(fn() => $checkout->aroundGetConfig($provider, function () { throw new RuntimeException('sentinel'); }),
        'checkout exception propagated');
    check($login->getBlockName() === AltchaBlock::class, 'checkout context restores after exception');

    $request->post = true;
    $request->action = 'captcha_refresh_index';
    $login = $makeModel('user_login');
    check($login->generate() === null, 'refresh route alone does not select image generation');
    $result = $refresh->aroundExecute($refreshAction, function () use ($makeModel, $login, $config) {
        foreach (['user_login', 'user_create', 'custom_frontend_form'] as $form) {
            $model = $makeModel($form);
            check($model->getBlockName() === DefaultCaptcha::class && $model->generate() === 'native-image',
                "declared $form supports native refresh");
            check(!$model->isCorrect('native-image-word'), "refresh context cannot validate a native word for $form");
        }
        foreach (['backend_login', 'undeclared_form', 'malformed/form', str_repeat('a', 129)] as $form) {
            $model = $makeModel($form);
            check($model->getBlockName() === AltchaBlock::class && $model->generate() === null,
                "refresh rejects unregistered frontend image generation: $form");
        }
        $config->fail = true;
        check($login->generate() === null, 'registry failure prevents extra refresh generation');
        $config->fail = false;
        return 'native-refresh-result';
    });
    check($result === 'native-refresh-result' && $login->getBlockName() === AltchaBlock::class,
        'native refresh context restored after success');
    expectException(fn() => $refresh->aroundExecute($refreshAction, function () { throw new RuntimeException('sentinel'); }),
        'refresh exception propagated');
    check($login->generate() === null, 'refresh context restored after exception');

    // Developer bypass is ALTCHA-only; the native image path is still validated.
    $state->mode = State::MODE_DEVELOPER;
    $request->secure = false;
    $config->bypass = true;
    $request->action = 'customer_ajax_login';
    $payment = $makeModel('payment_processing_request');
    check(!$payment->isCorrect('invalid') && !$login->isCorrect('invalid'), 'developer ALTCHA bypass does not disable native image validation');
    $state->mode = State::MODE_PRODUCTION;
    $request->secure = true;
    $config->bypass = false;

    // Google's native login guard also governs checkout config and customer-data UI.
    $config->google = true;
    $request->post = true;
    check($login->isRequired() === false, 'Google priority preserved on actual AJAX login');
    $request->post = false;
    $request->action = 'customer_section_load';
    check($login->isRequired() === true, 'customer data URL alone cannot delegate');
    $values = $customerData->aroundGetSectionData($section, fn() => [
        'user_login' => ['isRequired' => $login->isRequired()],
        'payment_processing_request' => ['isRequired' => $payment->isRequired()],
    ]);
    check($values === ['user_login' => ['isRequired' => false], 'payment_processing_request' => ['isRequired' => true]],
        'Google suppresses native login customer-data requirement only');
    check($login->isRequired() === true && $login->generate() === null, 'customer-data context restores policy and does not generate native image');
    expectException(fn() => $customerData->aroundGetSectionData($section, function () { throw new RuntimeException('sentinel'); }),
        'customer-data exception propagated');
    check($login->isRequired() === true, 'customer-data context restored after exception');
    $config->google = false;
    check($customerData->aroundGetSectionData($section, fn() => ['required' => $login->isRequired()]) === ['required' => true],
        'disabling Google restores native popup requirement');
    check($checkout->aroundGetConfig($provider, fn() => $login->generate()) === 'native-image',
        'disabling Google restores native checkout image generation');
    echo "OK: $checks native compatibility checks (isolated selection tests; no actual Magento images, API, checkout or Google requests).\n";
}
