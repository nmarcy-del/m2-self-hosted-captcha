<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin;

use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
use Magento\Captcha\Observer\CheckUserLoginBackendObserver;
use Magento\Framework\Event\Observer;

/** Restrict admin login delegation to the native authentication observer. */
class AdminLoginContext
{
    public function __construct(private readonly GoogleRecaptchaPriority $priority)
    {
    }

    public function aroundExecute(
        CheckUserLoginBackendObserver $subject,
        callable $proceed,
        Observer $observer
    ) {
        $event = $observer->getEvent();
        if ($event === null || $event->getName() !== 'admin_user_authenticate_before') {
            return $proceed($observer);
        }
        // Run the original observer, including its attempt accounting.
        return $this->priority->duringAdminLogin(static fn () => $proceed($observer));
    }
}
