<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/** Only identifiers declared in Magento's merged native CAPTCHA configuration. */
class ChallengeFormRegistry
{
    private const NATIVE_IMAGE_FORMS = [
        'sales_rule_coupon_request',
        'payment_processing_request',
        'payment_saving_request',
    ];

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    public function isNativeImageForm(string $formId): bool
    {
        return in_array($formId, self::NATIVE_IMAGE_FORMS, true);
    }

    public function supportsAltcha(string $formId): bool
    {
        return !$this->isNativeImageForm($formId) && $this->isKnown($formId);
    }

    public function isKnownFrontend(string $formId): bool
    {
        return $this->isDeclared($formId, ['captcha/frontend/areas']);
    }

    public function isKnown(string $formId): bool
    {
        return $this->isDeclared($formId, ['captcha/frontend/areas', 'captcha/backend/areas']);
    }

    private function isDeclared(string $formId, array $paths): bool
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $formId)) {
            return false;
        }

        foreach ($paths as $path) {
            $forms = $this->scopeConfig->getValue($path, 'default');
            if (is_array($forms) && isset($forms[$formId]) && is_array($forms[$formId])) {
                return true;
            }
        }

        return false;
    }
}
