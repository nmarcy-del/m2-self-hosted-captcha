<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class HttpBypass extends Value
{
    public function beforeSave()
    {
        if (!in_array($this->getValue(), ['0', '1', 0, 1], true)) {
            throw new LocalizedException(__('Choose a valid value for the ALTCHA HTTP bypass.'));
        }

        return parent::beforeSave();
    }
}
