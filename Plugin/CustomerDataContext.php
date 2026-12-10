<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin;

use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
use Magento\Captcha\CustomerData\Captcha;

/** The native login popup also updates its requirement from private customer data. */
class CustomerDataContext
{
    public function __construct(private readonly GoogleRecaptchaPriority $priority)
    {
    }

    public function aroundGetSectionData(Captcha $subject, callable $proceed): array
    {
        return $this->priority->duringCheckoutConfig($proceed);
    }
}
