<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;
use Magento\Framework\Event\ConfigInterface as EventConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;

/** Delegates only native form paths with an independently registered Google guard. */
class GoogleRecaptchaPriority
{
    private const STATUS_INTERFACE = 'Magento\\ReCaptchaUi\\Model\\IsCaptchaEnabledInterface';
    private const VERSION_MODULES = [
        'recaptcha' => 'Magento_ReCaptchaVersion2Checkbox',
        'invisible' => 'Magento_ReCaptchaVersion2Invisible',
        'recaptcha_v3' => 'Magento_ReCaptchaVersion3Invisible',
    ];
    private const COMMON_MODULES = [
        'Magento_ReCaptchaUi',
        'Magento_ReCaptchaValidationApi',
        'Magento_ReCaptchaValidation',
    ];
    // [area, Google key, integration module, [event => [observer name, instance suffix]]].
    // Each route is also an allowlist for server-side delegation (not just a form name).
    private const FORMS = [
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

    private int $adminLoginDepth = 0;
    private int $checkoutConfigDepth = 0;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ModuleManager $modules,
        private readonly EventConfigInterface $events,
        private readonly State $state,
        private readonly Http $request,
        private readonly ObjectManagerInterface $objectManager
    ) {
    }

    /** Rendering of a known native form can be suppressed independently of its page URL. */
    public function hidesWidget(string $formId): bool
    {
        try {
            return $this->hasGoogleGuard($formId);
        } catch (\Throwable) {
            // Keep the native requirement when optional integration cannot be resolved.
            return false;
        }
    }

    /** Never treat a submitted token, header, or form parameter as a delegation signal. */
    public function replacesRequirement(string $formId): bool
    {
        try {
            $form = self::FORMS[$formId] ?? null;
            if ($form === null) {
                return false;
            }

            if ($formId === 'backend_login') {
                // Backend authentication may be forwarded to a different route. Only the
                // native observer running on the shared authentication event may delegate.
                if ($this->adminLoginDepth === 0) {
                    return false;
                }
            } elseif ($formId === 'user_login' && $this->checkoutConfigDepth > 0) {
                // The native checkout provider only builds rendering configuration.
            } elseif (!$this->request->isPost()
                || !isset($form[3][strtolower($this->request->getFullActionName())])) {
                return false;
            }

            return $this->hasGoogleGuard($formId);
        } catch (\Throwable) {
            return false;
        }
    }

    public function duringAdminLogin(callable $callback)
    {
        ++$this->adminLoginDepth;
        try {
            return $callback();
        } finally {
            --$this->adminLoginDepth;
        }
    }

    public function duringCheckoutConfig(callable $callback)
    {
        ++$this->checkoutConfigDepth;
        try {
            return $callback();
        } finally {
            --$this->checkoutConfigDepth;
        }
    }

    private function hasGoogleGuard(string $formId): bool
    {
        $form = self::FORMS[$formId] ?? null;
        if ($form === null) {
            return false;
        }
        [$area, $key, $integration, $guards] = $form;
        if ($this->state->getAreaCode() !== $area) {
            return false;
        }

        $admin = $area === Area::AREA_ADMINHTML;
        $modules = [...self::COMMON_MODULES, 'Magento_' . $integration,
            $admin ? 'Magento_ReCaptchaAdminUi' : 'Magento_ReCaptchaFrontendUi'];
        foreach ($modules as $module) {
            if (!$this->modules->isEnabled($module)) {
                return false;
            }
        }

        // Match the same default/website scope used by Magento's area resolvers.
        $type = $this->scopeConfig->getValue(
            ($admin ? 'recaptcha_backend/type_for/' : 'recaptcha_frontend/type_for/') . $key,
            $admin ? ScopeConfigInterface::SCOPE_TYPE_DEFAULT : 'website'
        );
        if (!is_string($type) || !isset(self::VERSION_MODULES[$type])
            || !$this->modules->isEnabled(self::VERSION_MODULES[$type])) {
            return false;
        }

        // Check the merged event configuration, not merely that the package is installed.
        // For customer login both the regular and the AJAX submission guards are necessary.
        foreach ($guards as $action => [$name, $suffix]) {
            $event = $formId === 'backend_login' ? $action : 'controller_action_predispatch_' . $action;
            $observers = $this->events->getObservers($event);
            $observer = is_array($observers) ? ($observers[$name] ?? null) : null;
            $expected = 'Magento\\' . $integration . '\\Observer\\' . $suffix;
            if (!is_array($observer) || !empty($observer['disabled'])
                || ($observer['instance'] ?? null) !== $expected
                || (isset($observer['method']) && $observer['method'] !== 'execute')
                || !class_exists($expected)) {
                return false;
            }
        }

        // Optional integration: never require or autowire a Google class when absent.
        // This native service also checks public/private key availability for this form.
        if (!interface_exists(self::STATUS_INTERFACE)) {
            return false;
        }
        $status = $this->objectManager->get(self::STATUS_INTERFACE);
        return $status instanceof \Magento\ReCaptchaUi\Model\IsCaptchaEnabledInterface
            && $status->isCaptchaEnabledFor($key);
    }
}
