<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Del001\SelfHostedCaptcha\Block\Captcha as CaptchaBlock;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Captcha\Helper\Data as CaptchaData;
use Magento\Captcha\Model\DefaultModel;
use Magento\Captcha\Model\ResourceModel\LogFactory;
use Magento\Framework\Math\Random;
use Magento\Framework\Session\SessionManagerInterface;

class AltchaModel extends DefaultModel
{
    public function __construct(
        SessionManagerInterface $session,
        CaptchaData $captchaData,
        LogFactory $resLogFactory,
        $formId,
        private readonly ChallengeValidator $challengeValidator,
        private readonly InsecureContextBypass $insecureContextBypass,
        private readonly GoogleRecaptchaPriority $recaptchaPriority,
        private readonly NativeCaptchaCompatibility $nativeCompatibility,
        ?Random $randomMath = null,
        ?UserContextInterface $userContext = null
    ) {
        parent::__construct(
            $session,
            $captchaData,
            $resLogFactory,
            $formId,
            $randomMath,
            $userContext
        );
    }

    public function generate()
    {
        if ($this->nativeCompatibility->usesNativeRendering((string) $this->formId)) {
            return parent::generate();
        }

        // The ALTCHA challenge is generated lazily by the widget endpoint.
    }

    public function isRequired($login = null)
    {
        $required = parent::isRequired($login);
        if ($required && $this->recaptchaPriority->replacesRequirement((string) $this->formId)) {
            return false;
        }
        return $required;
    }

    public function isCorrect($word)
    {
        if ($this->nativeCompatibility->usesNativeValidation((string) $this->formId)) {
            return is_string($word) && parent::isCorrect($word);
        }

        if ($this->insecureContextBypass->isAllowed()) {
            return true;
        }

        if (!is_string($word)) {
            return false;
        }

        return $this->challengeValidator->validate(
            $word,
            (string) $this->formId
        );
    }

    public function getBlockName()
    {
        if ($this->nativeCompatibility->usesNativeRendering((string) $this->formId)) {
            return parent::getBlockName();
        }

        return CaptchaBlock::class;
    }
}
