<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Del001\SelfHostedCaptcha\Block\Captcha as CaptchaBlock;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Captcha\Helper\Data as CaptchaData;
use Magento\Captcha\Model\DefaultModel;
use Magento\Captcha\Model\ResourceModel\LogFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Math\Random;
use Magento\Framework\Session\SessionManagerInterface;

class AltchaModel extends DefaultModel
{
    private const XML_PATH_BYPASS_INSECURE_CONTEXT =
        'self_hosted_captcha/general/bypass_insecure_context';

    public function __construct(
        SessionManagerInterface $session,
        CaptchaData $captchaData,
        LogFactory $resLogFactory,
                                $formId,
        private readonly ChallengeValidator $challengeValidator,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly HttpRequest $request,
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
        // The challenge is generated lazily by the widget endpoint.
    }

    public function isCorrect($word)
    {
        if (
            $this->scopeConfig->isSetFlag(
                self::XML_PATH_BYPASS_INSECURE_CONTEXT
            )
            && !$this->request->isSecure()
        ) {
            return true;
        }

        return $this->challengeValidator->validate(
            (string) $word,
            (string) $this->formId
        );
    }

    public function getBlockName()
    {
        return CaptchaBlock::class;
    }
}
