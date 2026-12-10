<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin;

use Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility;
use Magento\Captcha\Controller\Refresh\Index;

/** Keep the existing native image refresh contract for declared frontend forms. */
class NativeRefreshContext
{
    public function __construct(private readonly NativeCaptchaCompatibility $compatibility)
    {
    }

    public function aroundExecute(Index $subject, callable $proceed)
    {
        return $this->compatibility->duringRefresh($proceed);
    }
}
