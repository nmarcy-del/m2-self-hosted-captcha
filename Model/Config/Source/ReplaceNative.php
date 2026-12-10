<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ReplaceNative implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 1, 'label' => __('Yes (use ALTCHA)')],
            ['value' => 0, 'label' => __('No (keep Magento image CAPTCHA)')],
        ];
    }
}
