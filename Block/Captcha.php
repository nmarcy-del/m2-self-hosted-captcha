<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Block;

use Magento\Captcha\Block\Captcha\DefaultCaptcha;
use Magento\Captcha\Helper\Data as CaptchaData;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class Captcha extends DefaultCaptcha
{
    private const XML_PATH_BYPASS_INSECURE_CONTEXT =
        'self_hosted_captcha/general/bypass_insecure_context';

    protected $_template =
        'Del001_SelfHostedCaptcha::captcha.phtml';

    public function __construct(
        Context $context,
        CaptchaData $captchaData,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly HttpRequest $request,
        array $data = []
    ) {
        parent::__construct(
            $context,
            $captchaData,
            $data
        );
    }

    protected function _toHtml()
    {
        if ($this->shouldBypassCaptcha()) {
            return '';
        }

        return parent::_toHtml();
    }

    private function shouldBypassCaptcha(): bool
    {
        return $this->scopeConfig->isSetFlag(
                self::XML_PATH_BYPASS_INSECURE_CONTEXT
            ) && !$this->request->isSecure();
    }

    public function getChallengeUrl(): string
    {
        $store =
            $this->storeManager->getStore();

        if ((int) $store->getId() === 0) {
            $store =
                $this->storeManager
                    ->getDefaultStoreView();
        }

        if ($store === null) {
            throw new \RuntimeException(
                'No storefront is available for the CAPTCHA challenge route.'
            );
        }

        $url =
            $store->getUrl(
                'del001_captcha/challenge/index',
                [
                    '_nosid' => true,
                    '_query' => [
                        'form_id' =>
                            (string) $this->getFormId()
                    ]
                ]
            );

        $parts =
            parse_url(
                $url
            );

        if ($parts === false) {
            return $url;
        }

        $relativeUrl =
            $parts['path']
            ?? '/';

        if (!empty($parts['query'])) {
            $relativeUrl .=
                '?'
                . $parts['query'];
        }

        return $relativeUrl;
    }

    public function getInputName(): string
    {
        return sprintf(
            '%s[%s]',
            CaptchaData::INPUT_NAME_FIELD_VALUE,
            (string) $this->getFormId()
        );
    }
}
