<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Block\Adminhtml\Config;

use Del001\SelfHostedCaptcha\Plugin\Adminhtml\ConfigAccess;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

class ProtectedField extends Field
{
    public function render(AbstractElement $element)
    {
        if (!$this->_authorization->isAllowed(ConfigAccess::EDIT_RESOURCE)) {
            $element->setDisabled(true);
            $element->setIsDisableInheritance(true);
        }

        return parent::render($element);
    }
}
