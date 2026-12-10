<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin;

use Del001\SelfHostedCaptcha\Block\Captcha;
use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
use Magento\Captcha\Block\Captcha\DefaultCaptcha;

class GoogleCaptchaRendering
{
    public function __construct(private readonly GoogleRecaptchaPriority $priority)
    {
    }

    public function aroundToHtml(DefaultCaptcha $subject, callable $proceed): string
    {
        // The ALTCHA block already performs the same check before rendering.
        if (!($subject instanceof Captcha) && $this->priority->hidesWidget((string) $subject->getFormId())) {
            return '';
        }
        return $proceed();
    }
}
