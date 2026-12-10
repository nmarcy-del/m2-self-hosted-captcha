<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Block;

use Magento\Captcha\Block\Captcha\DefaultCaptcha;
use Magento\Captcha\Helper\Data as CaptchaData;
use Del001\SelfHostedCaptcha\Model\InsecureContextBypass;
use Del001\SelfHostedCaptcha\Model\GoogleRecaptchaPriority;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\StoreManagerInterface;

class Captcha extends DefaultCaptcha
{
    protected $_template =
        'Del001_SelfHostedCaptcha::captcha.phtml';

    public function __construct(
        Context $context,
        CaptchaData $captchaData,
        private readonly StoreManagerInterface $storeManager,
        private readonly InsecureContextBypass $insecureContextBypass,
        private readonly GoogleRecaptchaPriority $recaptchaPriority,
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
        if ($this->insecureContextBypass->isAllowed()
            || $this->recaptchaPriority->hidesWidget((string) $this->getFormId())
        ) {
            return '';
        }

        return parent::_toHtml();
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

        // Store::getUrl uses the active area's URL builder, including the
        // backend prefix and secret key in adminhtml. The challenge is frontend.
        $basePath = parse_url($store->getBaseUrl(UrlInterface::URL_TYPE_LINK), PHP_URL_PATH);
        if ($basePath === false) {
            throw new \RuntimeException('Invalid storefront link URL for the CAPTCHA challenge route.');
        }

        // Magento's link base already includes the installation path, index.php
        // when rewrites are disabled, and the store code when enabled.
        return rtrim($basePath ?? '', '/') . '/del001_captcha/challenge/index/?'
            . http_build_query(['form_id' => (string) $this->getFormId()], '', '&', PHP_QUERY_RFC3986);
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
