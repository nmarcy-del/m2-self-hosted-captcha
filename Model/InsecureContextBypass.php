<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\State;

/** A development-only exception shared by rendering and validation. */
class InsecureContextBypass
{
    public const XML_PATH = 'self_hosted_captcha/general/bypass_insecure_context';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly HttpRequest $request,
        private readonly State $state
    ) {
    }

    public function isAllowed(): bool
    {
        try {
            return $this->state->getMode() === State::MODE_DEVELOPER
                && in_array($this->scopeConfig->getValue(self::XML_PATH), ['1', 1], true)
                && !$this->request->isSecure();
        } catch (\Throwable) {
            // Configuration or request failures must never enable a bypass.
            return false;
        }
    }
}
