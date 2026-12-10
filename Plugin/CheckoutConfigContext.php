<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin;

use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
use Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility;
use Magento\Captcha\Model\Checkout\ConfigProvider;

/** Scope the rendering-only decision to the native checkout CAPTCHA config provider. */
class CheckoutConfigContext
{
    public function __construct(
        private readonly GoogleRecaptchaPriority $priority,
        private readonly NativeCaptchaCompatibility $compatibility
    ) {
    }

    public function aroundGetConfig(ConfigProvider $subject, callable $proceed)
    {
        return $this->compatibility->duringCheckoutConfig(
            fn() => $this->priority->duringCheckoutConfig($proceed)
        );
    }
}
