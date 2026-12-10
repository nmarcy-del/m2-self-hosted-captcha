<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class HttpBypass implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => '0', 'label' => __('No (keep ALTCHA validation)')],
            ['value' => '1', 'label' => __('Yes (developer HTTP only)')],
        ];
    }
}
