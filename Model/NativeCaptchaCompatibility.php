<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\State;

/** Preserve Magento's image CAPTCHA on paths not yet adapted to the ALTCHA widget. */
class NativeCaptchaCompatibility
{
    public const REPLACE_NATIVE_PATH = 'self_hosted_captcha/general/replace_native';
    private const API_AREAS = ['webapi_rest', 'webapi_soap', 'graphql'];

    private int $checkoutDepth = 0;
    private int $refreshDepth = 0;

    public function __construct(
        private readonly State $state,
        private readonly Http $request,
        private readonly ChallengeFormRegistry $forms,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /** Select by server-owned form ID and dispatch context, never token format or headers. */
    public function usesNativeValidation(string $formId): bool
    {
        if ($this->forms->isNativeImageForm($formId)) {
            return true;
        }
        try {
            $area = $this->state->getAreaCode();
            if (in_array($area, self::API_AREAS, true)) {
                return true;
            }
            if (in_array($area, ['frontend', 'adminhtml'], true)) {
                $replace = $this->scopeConfig->getValue(self::REPLACE_NATIVE_PATH);
                if (!in_array($replace, [1, '1'], true)
                    && ($area === 'frontend' ? $this->forms->isKnownFrontend($formId) : $this->forms->isKnown($formId))) {
                    return true;
                }
            }
            return $area === 'frontend'
                && $formId === 'user_login'
                && $this->request->isPost()
                && strtolower($this->request->getFullActionName()) === 'customer_ajax_login';
        } catch (\Throwable) {
            // An unknown context must not accept an image proof instead of ALTCHA.
            return false;
        }
    }

    /** Rendering contexts do not select a different validation algorithm. */
    public function usesNativeRendering(string $formId): bool
    {
        if ($this->usesNativeValidation($formId)) {
            return true;
        }
        try {
            if ($this->state->getAreaCode() !== 'frontend') {
                return false;
            }
            return ($formId === 'user_login' && $this->checkoutDepth > 0)
                || ($this->refreshDepth > 0 && $this->forms->isKnownFrontend($formId));
        } catch (\Throwable) {
            return false;
        }
    }

    public function duringCheckoutConfig(callable $callback)
    {
        ++$this->checkoutDepth;
        try {
            return $callback();
        } finally {
            --$this->checkoutDepth;
        }
    }

    public function duringRefresh(callable $callback)
    {
        ++$this->refreshDepth;
        try {
            return $callback();
        } finally {
            --$this->refreshDepth;
        }
    }
}
