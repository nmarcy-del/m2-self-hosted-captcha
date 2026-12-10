<?php

declare(strict_types=1);

// Isolated optional-module and Magento event doubles. Never load in Magento.
namespace Magento\ReCaptchaUi\Model {
    interface IsCaptchaEnabledInterface {
        public function isCaptchaEnabledFor(string $key): bool;
    }
}
namespace Magento\ReCaptchaCustomer\Observer {
    class LoginObserver {} class AjaxLoginObserver {} class CreateCustomerObserver {}
    class ForgotPasswordObserver {} class EditCustomerObserver {}
}
namespace Magento\ReCaptchaUser\Observer { class LoginObserver {} class ForgotPasswordObserver {} }
namespace Magento\ReCaptchaContact\Observer { class ContactFormObserver {} }
namespace Magento\ReCaptchaWishlist\Observer { class ShareWishlistObserver {} }
namespace Magento\ReCaptchaSendFriend\Observer { class SendFriendObserver {} }

namespace {
    require __DIR__ . '/security-contract-doubles.php';
    $root = dirname(__DIR__, 2);
    foreach (['Model/InsecureContextBypass', 'Model/ChallengeValidator', 'Model/GoogleRecaptchaPriority',
        'Model/ChallengeFormRegistry', 'Model/NativeCaptchaCompatibility', 'Model/AltchaModel', 'Block/Captcha', 'Plugin/AdminLoginContext', 'Plugin/CheckoutConfigContext'] as $path) {
        require $root . '/' . $path . '.php';
    }

    use Del001\SelfHostedCaptcha\Block\Captcha;
    use Del001\SelfHostedCaptcha\Model\AltchaModel;
    use Del001\SelfHostedCaptcha\Model\ChallengeValidator;
    use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
    use Del001\SelfHostedCaptcha\Model\InsecureContextBypass;
    use Del001\SelfHostedCaptcha\Plugin\AdminLoginContext;
    use Del001\SelfHostedCaptcha\Plugin\CheckoutConfigContext;
    use Magento\Captcha\Helper\Data;
    use Magento\Captcha\Model\Checkout\ConfigProvider;
    use Magento\Captcha\Model\ResourceModel\LogFactory;
    use Magento\Captcha\Observer\CheckUserLoginBackendObserver;
    use Magento\Framework\App\Config\ScopeConfigInterface;
    use Magento\Framework\App\Request\Http;
    use Magento\Framework\App\State;
    use Magento\Framework\Event\ConfigInterface;
    use Magento\Framework\Event\Observer;
    use Magento\Framework\Module\Manager;
    use Magento\Framework\ObjectManagerInterface;
    use Magento\Framework\Session\SessionManagerInterface;
    use Magento\Framework\View\Element\Template\Context;
    use Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface;
    use Magento\Store\Model\StoreManagerInterface;

    final class PriorityConfig implements ScopeConfigInterface {
        public array $values = [];
        public array $reads = [];
        public string $website = 'one';
        public bool $fail = false;
        public function getValue($path = null, $scopeType = 'default', $scopeCode = null) {
            if ($this->fail) { throw new RuntimeException('config unavailable'); }
            $this->reads[] = [$path, $scopeType, $scopeCode];
            return $this->values[$scopeType === 'website' ? $this->website : $scopeType][$path] ?? null;
        }
        public function isSetFlag($path, $scopeType = 'default', $scopeCode = null) { return false; }
    }
    final class PriorityEvents implements ConfigInterface {
        public array $observers = [];
        public bool $fail = false;
        public function getObservers($eventName) {
            if ($this->fail) { throw new RuntimeException('events unavailable'); }
            return $this->observers[$eventName] ?? [];
        }
    }
    final class GoogleStatus implements IsCaptchaEnabledInterface {
        public bool $enabled = true;
        public bool $fail = false;
        public array $keys = [];
        public function isCaptchaEnabledFor(string $key): bool {
            $this->keys[] = $key;
            if ($this->fail) { throw new RuntimeException('keys unavailable'); }
            return $this->enabled;
        }
    }
    final class PriorityObjects implements ObjectManagerInterface {
        public int $calls = 0;
        public bool $fail = false;
        public function __construct(public mixed $status) {}
        public function get($type) {
            ++$this->calls;
            if ($this->fail || $type !== IsCaptchaEnabledInterface::class) {
                throw new RuntimeException('optional service unavailable');
            }
            return $this->status;
        }
    }
    final class RejectingValidator extends ChallengeValidator {
        public array $calls = [];
        public function __construct() {}
        public function validate(string $payload, string $formId): bool {
            $this->calls[] = [$payload, $formId];
            return false;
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
        $seen = false;
        try { $callback(); } catch (RuntimeException $e) { $seen = $e->getMessage() === 'sentinel'; }
        check($seen, $label);
    }

    // Expected native registry is independent from the candidate implementation.
    $forms = [
        'user_login' => ['frontend', 'customer_login', 'ReCaptchaCustomer', [
            'customer_account_loginpost' => ['recaptcha_on_login', 'LoginObserver'],
            'customer_ajax_login' => ['recaptcha_on_ajax_login', 'AjaxLoginObserver'],
        ]],
        'user_create' => ['frontend', 'customer_create', 'ReCaptchaCustomer', [
            'customer_account_createpost' => ['recaptcha_on_create_user', 'CreateCustomerObserver'],
        ]],
        'user_forgotpassword' => ['frontend', 'customer_forgot_password', 'ReCaptchaCustomer', [
            'customer_account_forgotpasswordpost' => ['recaptcha_on_forgot_password', 'ForgotPasswordObserver'],
        ]],
        'user_edit' => ['frontend', 'customer_edit', 'ReCaptchaCustomer', [
            'customer_account_editpost' => ['recaptcha_on_edit_customer', 'EditCustomerObserver'],
        ]],
        'contact_us' => ['frontend', 'contact', 'ReCaptchaContact', [
            'contact_index_post' => ['recaptcha_on_contact_form', 'ContactFormObserver'],
        ]],
        'share_wishlist_form' => ['frontend', 'wishlist', 'ReCaptchaWishlist', [
            'wishlist_index_send' => ['recaptcha_on_share_wish', 'ShareWishlistObserver'],
        ]],
        'product_sendtofriend_form' => ['frontend', 'sendfriend', 'ReCaptchaSendFriend', [
            'sendfriend_product_sendmail' => ['recaptcha_on_send_to_a_friend', 'SendFriendObserver'],
        ]],
        'backend_forgotpassword' => ['adminhtml', 'user_forgot_password', 'ReCaptchaUser', [
            'adminhtml_auth_forgotpassword' => ['recaptcha', 'ForgotPasswordObserver'],
        ]],
        'backend_login' => ['adminhtml', 'user_login', 'ReCaptchaUser', [
            'admin_user_authenticate_before' => ['recaptcha', 'LoginObserver'],
        ]],
    ];
    $config = new PriorityConfig();
    $config->values['default'][\Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility::REPLACE_NATIVE_PATH] = '1';
    $events = new PriorityEvents();
    $modules = new Manager();
    $state = new State();
    $request = new Http(true);
    $status = new GoogleStatus();
    $objects = new PriorityObjects($status);
    $priority = new GoogleRecaptchaPriority($config, $modules, $events, $state, $request, $objects);
    $adminContext = new AdminLoginContext($priority);
    $compatibility = new \Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility($state, $request,
        new \Del001\SelfHostedCaptcha\Model\ChallengeFormRegistry($config), $config);
    $checkoutContext = new CheckoutConfigContext($priority, $compatibility);
    $bypass = new InsecureContextBypass($config, $request, $state);
    $validator = new RejectingValidator();
    $helper = new Data();
    $session = new class implements SessionManagerInterface {};
    $stores = new class implements StoreManagerInterface {};
    $makeModel = fn(string $form) => new AltchaModel($session, $helper, new LogFactory(), $form, $validator, $bypass, $priority, $compatibility);
    $makeBlock = fn(string $form) => new Captcha(new Context(), $helper, $stores, $bypass, $priority, ['form_id' => $form]);
    foreach (['ReCaptchaUi', 'ReCaptchaValidationApi', 'ReCaptchaValidation', 'ReCaptchaAdminUi',
        'ReCaptchaFrontendUi', 'ReCaptchaVersion2Checkbox', 'ReCaptchaVersion2Invisible',
        'ReCaptchaVersion3Invisible', 'ReCaptchaCustomer', 'ReCaptchaUser', 'ReCaptchaContact',
        'ReCaptchaWishlist', 'ReCaptchaSendFriend'] as $module) {
        $modules->enabled['Magento_' . $module] = true;
    }
    foreach ($forms as $form => [$area, $key, $integration, $guards]) {
        $registryPath = $area === 'adminhtml' ? 'captcha/backend/areas' : 'captcha/frontend/areas';
        $config->values['default'][$registryPath][$form] = ['label' => $form];
        $path = ($area === 'adminhtml' ? 'recaptcha_backend/type_for/' : 'recaptcha_frontend/type_for/') . $key;
        $config->values[$area === 'adminhtml' ? 'default' : 'one'][$path] = 'recaptcha';
        foreach ($guards as $action => [$name, $suffix]) {
            $event = $form === 'backend_login' ? $action : 'controller_action_predispatch_' . $action;
            $events->observers[$event][$name] = ['instance' => 'Magento\\' . $integration . '\\Observer\\' . $suffix];
        }
    }
    $allModules = $modules->enabled;
    $allObservers = $events->observers;
    $allValues = $config->values;

    // Each mapping checks the same Google key, scope and UI suppression for all native types.
    foreach (['recaptcha', 'invisible', 'recaptcha_v3'] as $type) {
        foreach ($forms as $form => [$area, $key, $integration, $guards]) {
            $state->area = $area;
            $path = ($area === 'adminhtml' ? 'recaptcha_backend/type_for/' : 'recaptcha_frontend/type_for/') . $key;
            $config->values[$area === 'adminhtml' ? 'default' : 'one'][$path] = $type;
            $request->post = false;
            $request->action = 'unrelated_page';
            check($priority->hidesWidget($form) && end($status->keys) === $key
                && end($config->reads) === [$path, $area === 'adminhtml' ? 'default' : 'website', null],
                "$form / $type uses its native key and scope");
            check($makeBlock($form)->toHtml() === '', "$form / $type suppresses widget");
            $model = $makeModel($form);
            check($model->isRequired('native-user') === true && $model->lastLogin === 'native-user',
                "$form / $type keeps requirement outside a known submission context");
            $request->post = true;
            foreach (array_keys($guards) as $action) {
                $request->action = $action;
                if ($form === 'backend_login') {
                    $result = $priority->duringAdminLogin(fn() => $model->isRequired('native-user'));
                } else {
                    $result = $model->isRequired('native-user');
                }
                check($result === false, "$form / $type delegates $action");
            }
        }
    }
    $config->values = $allValues;
    $state->area = 'frontend';
    $request->post = true;
    $request->action = 'customer_account_loginPost';
    $model = $makeModel('user_login');
    check($model->isRequired() === false, 'native mixed-case loginPost route accepted');
    $request->action = 'extension_account_loginpost';
    $request->parameter = 'user_login';
    $request->server = ['HTTP_X_FORWARDED_FOR' => '127.0.0.1', 'HTTP_X_RECAPTCHA' => 'true'];
    check($model->isRequired() === true, 'unrelated POST and client inputs cannot delegate validation');
    $request->action = 'customer_account_loginpost';
    $request->post = false;
    check($model->isRequired() === true, 'ordinary GET is not a delegated validation context');
    $request->post = true;
    $model->nativeRequired = false;
    $calls = $objects->calls;
    check($model->isRequired() === false && $objects->calls === $calls, 'native disabled/not-required result preserved without Google lookup');
    $model->nativeRequired = true;
    check(!$model->isCorrect('') && !$model->isCorrect('untrusted-google-token') && !$model->isCorrect(['bad']),
        'direct ALTCHA validation never accepts an arbitrary Google token');
    check($validator->calls === [['', 'user_login'], ['untrusted-google-token', 'user_login']],
        'existing validator remains the only non-development isCorrect path');

    $keyPath = 'recaptcha_frontend/type_for/customer_login';
    $config->website = 'two';
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'website without Google configuration retains ALTCHA');
    $config->values['two'][$keyPath] = 'recaptcha_v3';
    check($priority->hidesWidget('user_login') && $model->isRequired() === false, 'website with independent Google configuration delegates');
    $config->website = 'one';
    $config->values['one'][$keyPath] = '';
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true
        && $makeBlock('user_login')->toHtml() !== '', 'turning Google off restores native requirement and widget');
    check($priority->hidesWidget('contact_us'), 'different form retains its own Google configuration');
    foreach ([null, false, 1, '0', 'third_party_type'] as $type) {
        $config->values['one'][$keyPath] = $type;
        check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'unsupported Google type retains ALTCHA: ' . json_encode($type));
    }
    $config->values = $allValues;
    $status->enabled = false;
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'native status false (missing keys) retains ALTCHA');
    $status->enabled = true;
    foreach (['Magento_ReCaptchaUi', 'Magento_ReCaptchaValidationApi', 'Magento_ReCaptchaValidation',
        'Magento_ReCaptchaFrontendUi', 'Magento_ReCaptchaCustomer', 'Magento_ReCaptchaVersion2Checkbox'] as $module) {
        $modules->enabled[$module] = false;
        $calls = $objects->calls;
        check(!$priority->hidesWidget('user_login') && $model->isRequired() === true && $objects->calls === $calls,
            "disabled $module retains ALTCHA without optional service lookup");
        $modules->enabled = $allModules;
    }
    $modules->enabled['Magento_ReCaptchaWishlist'] = false;
    check(!$priority->hidesWidget('share_wishlist_form'), 'older Magento without optional Wishlist integration keeps ALTCHA');
    $modules->enabled = $allModules;
    $event = 'controller_action_predispatch_customer_account_loginpost';
    $events->observers[$event] = [];
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'missing login observer retains ALTCHA');
    $events->observers = $allObservers;
    $events->observers['controller_action_predispatch_customer_ajax_login'] = [];
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'missing AJAX observer keeps login protection consistent');
    $events->observers = $allObservers;
    foreach ([['disabled' => true], ['instance' => 'Untrusted\\Other'], ['method' => 'notExecute']] as $delta) {
        $events->observers[$event]['recaptcha_on_login'] = array_replace($allObservers[$event]['recaptcha_on_login'], $delta);
        check(!$priority->hidesWidget('user_login') && $model->isRequired() === true,
            'disabled/replaced observer retains ALTCHA: ' . array_key_first($delta));
    }
    $events->observers = $allObservers;
    foreach ([$config, $events, $modules, $status, $objects] as $dependency) {
        $dependency->fail = true;
        check(!$priority->hidesWidget('user_login') && $model->isRequired() === true,
            'failure retains ALTCHA: ' . get_class($dependency));
        $dependency->fail = false;
    }
    $objects->status = new stdClass();
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'wrong optional service instance cannot delegate');
    $objects->status = $status;
    $state->failArea = true;
    check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, 'unknown application area retains ALTCHA');
    $state->failArea = false;
    foreach (['webapi_rest', 'graphql', 'crontab', 'adminhtml'] as $area) {
        $state->area = $area;
        check(!$priority->hidesWidget('user_login') && $model->isRequired() === true, "frontend key cannot delegate in $area");
    }
    $state->area = 'frontend';
    foreach (['unknown_form', 'sales_rule_coupon_request', 'payment_processing_request', 'backend_login'] as $form) {
        check(!$priority->hidesWidget($form) && $makeModel($form)->isRequired() === true, "unmapped or wrong-area form remains native: $form");
    }

    // Native admin observer context, including forwarded URLs and exceptions.
    $state->area = 'adminhtml';
    $request->action = 'adminhtml_dashboard_index';
    $admin = $makeModel('backend_login');
    $eventObject = new class { public function getName() { return 'admin_user_authenticate_before'; } };
    $observer = new Observer($eventObject);
    $native = new CheckUserLoginBackendObserver();
    $nativeCalls = 0;
    $result = $adminContext->aroundExecute($native, function ($passed) use ($observer, $admin, &$nativeCalls) {
        check($passed === $observer && $admin->isRequired('admin') === false, 'admin native observer delegates within actual authentication event');
        ++$nativeCalls;
        return 'native-return-value';
    }, $observer);
    check($result === 'native-return-value' && $nativeCalls === 1 && $admin->lastLogin === 'admin',
        'admin observer proceeds and retains original attempt-accounting path');
    check($admin->isRequired() === true, 'admin context restored after success');
    $badEvent = new Observer(new class { public function getName() { return 'other_event'; } });
    check($adminContext->aroundExecute($native, fn($arg) => $admin->isRequired(), $badEvent) === true,
        'other admin event cannot delegate');
    expectException(fn() => $adminContext->aroundExecute($native, function ($arg) {
        throw new RuntimeException('sentinel');
    }, $observer), 'admin native exception propagated');
    check($admin->isRequired() === true, 'admin context restored after exception');
    $events->observers['admin_user_authenticate_before']['recaptcha']['disabled'] = true;
    check($adminContext->aroundExecute($native, fn($arg) => $admin->isRequired(), $observer) === true
        && $makeBlock('backend_login')->toHtml() !== '', 'disabled admin Google observer keeps native protection');
    $events->observers = $allObservers;
    $config->values['default']['recaptcha_backend/type_for/user_login'] = '0';
    check(!$priority->hidesWidget('backend_login') && $adminContext->aroundExecute($native, fn($arg) => $admin->isRequired(), $observer) === true,
        'admin config off is not overridden by storefront configuration');
    $config->values = $allValues;

    // Checkout provider is a rendering context only; no broad checkout/API bypass.
    $state->area = 'frontend';
    $request->post = false;
    $request->action = 'checkout_index_index';
    $provider = new ConfigProvider();
    $payment = $makeModel('payment_processing_request');
    $values = $checkoutContext->aroundGetConfig($provider, fn() => [$model->isRequired(), $payment->isRequired()]);
    check($values === [false, true], 'checkout rendering suppresses native login only, not payment requirement');
    check($model->isRequired() === true, 'checkout context restored after success');
    expectException(fn() => $checkoutContext->aroundGetConfig($provider, function () {
        throw new RuntimeException('sentinel');
    }), 'checkout native exception propagated');
    check($model->isRequired() === true, 'checkout context restored after exception');
    $config->values['one'][$keyPath] = '0';
    check($checkoutContext->aroundGetConfig($provider, fn() => $model->isRequired()) === true, 'checkout login keeps native CAPTCHA when Google disabled');
    echo "OK: $checks reCAPTCHA priority checks (isolated Magento/Google doubles; no real Google request or Magento runtime).\n";
}
