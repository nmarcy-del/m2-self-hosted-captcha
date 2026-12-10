<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin\Adminhtml;

use Del001\SelfHostedCaptcha\Model\InsecureContextBypass;
use Del001\SelfHostedCaptcha\Model\NativeCaptchaCompatibility;
use Magento\Config\Block\System\Config\Edit;
use Magento\Config\Console\Command\ConfigSet\LockProcessor;
use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\Config;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Config\Model\Config\ScopeDefiner;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class ConfigAccess
{
    public const EDIT_RESOURCE = 'Del001_SelfHostedCaptcha::configuration';
    private const VIEW_RESOURCE = 'Del001_SelfHostedCaptcha::view_configuration';
    private const SECTION = 'self_hosted_captcha';
    private const NATIVE_GROUPS = ['storefront' => 'customer', 'admin' => 'admin'];
    private const NATIVE_FIELDS = ['enable', 'forms', 'mode', 'failed_attempts_login'];

    private bool $executingAdminSave = false;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Structure $structure,
        private readonly ScopeDefiner $scopeDefiner,
        private readonly SettingChecker $settingChecker,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function afterIsAllowed(Section $subject, bool $allowed): bool
    {
        return $allowed || ($subject->getId() === self::SECTION
            && $this->authorization->isAllowed(self::VIEW_RESOURCE));
    }

    public function afterIsVisible(Group|Section $subject, bool $visible): bool
    {
        if (!$visible) {
            return false;
        }
        $scope = $this->scopeDefiner->getScope();
        if ($subject instanceof Section) {
            return $subject->getId() !== self::SECTION || ($scope !== ScopeInterface::SCOPE_STORE
                && ($scope !== ScopeInterface::SCOPE_WEBSITE || $this->nativeAllowed('customer')));
        }
        $group = $subject->getId();
        if ($subject->getPath() !== self::SECTION . '/' . $group) {
            return true;
        }
        if ($scope === ScopeInterface::SCOPE_STORE || ($scope === ScopeInterface::SCOPE_WEBSITE && $group !== 'storefront')) {
            return false;
        }
        return !isset(self::NATIVE_GROUPS[$group]) || $this->nativeAllowed(self::NATIVE_GROUPS[$group]);
    }

    public function aroundExecute(Save $subject, callable $proceed)
    {
        // This action also exists in versions whose Save controller has no getConfigData().
        $previous = $this->executingAdminSave;
        $this->executingAdminSave = true;
        try {
            return $proceed();
        } finally {
            $this->executingAdminSave = $previous;
        }
    }

    public function beforeProcess(LockProcessor $subject, $path, $value, $scope): void
    {
        if (in_array($path, [InsecureContextBypass::XML_PATH, NativeCaptchaCompatibility::REPLACE_NATIVE_PATH,
            self::SECTION . '/replacement/replace_native'], true)) {
            // Magento's deployment-file processor does not run Config::save().
            $this->assertGlobalScope($scope === 'default');
            $this->assertBinaryValue($path, $value);
        }
    }

    public function afterSetLayout(Edit $subject, Edit $result): Edit
    {
        if ($subject->getRequest()->getParam('section') === self::SECTION
            && !$this->authorization->isAllowed(self::EDIT_RESOURCE)) {
            $subject->getToolbar()->unsetChild('save_button');
        }
        return $result;
    }

    public function beforeSave(Config $subject): void
    {
        $section = $subject->getSection();
        $groups = $subject->getGroups() ?? [];
        if ($this->executingAdminSave) {
            $this->assertAdminAcl($section, $groups);
        }
        if ($section !== self::SECTION) {
            if (in_array($section, self::NATIVE_GROUPS, true) && isset($groups['captcha'])) {
                $this->guardNativeFields($subject, $section, $groups['captcha']);
                $subject->setGroups($groups);
            }
            return;
        }

        foreach ($groups as $id => &$group) {
            if (isset(self::NATIVE_GROUPS[$id])) {
                $this->guardNativeFields($subject, self::NATIVE_GROUPS[$id], $group);
                continue;
            }
            $this->assertGlobalScope($this->scopeFlag($subject) === 'showInDefault');
            $this->guardGlobalField($subject, $group, 'replace_native', NativeCaptchaCompatibility::REPLACE_NATIVE_PATH);
            $this->guardGlobalField($subject, $group, 'bypass_insecure_context', InsecureContextBypass::XML_PATH);
        }
        unset($group);
        $subject->setGroups($groups);
    }

    private function assertAdminAcl(?string $section, array $groups): void
    {
        if ($section === self::SECTION) {
            // Magento accepts the section's read permission when dispatching Save.
            if (!$this->authorization->isAllowed(self::EDIT_RESOURCE)) {
                throw new LocalizedException(__('You do not have permission to save the ALTCHA configuration.'));
            }
            $nativeSections = array_intersect_key(self::NATIVE_GROUPS, $groups);
        } else {
            // Magento can authorize the requested section through its first field's alias.
            $nativeSections = in_array($section, self::NATIVE_GROUPS, true) ? [$section] : [];
        }
        foreach ($nativeSections as $nativeSection) {
            if (!$this->nativeAllowed($nativeSection)) {
                throw new LocalizedException(__('You do not have permission to save this Magento configuration.'));
            }
        }
    }

    private function assertGlobalScope(bool $global): void
    {
        if (!$global) {
            throw new LocalizedException(__('ALTCHA settings can only be changed in Default Config.'));
        }
    }

    private function guardGlobalField(Config $config, array &$group, string $field, string $path): void
    {
        $data = $group['fields'][$field] ?? null;
        if ($data === null) {
            return;
        }
        if ($this->isLocked($config, $path)) {
            unset($group['fields'][$field]);
        } elseif (empty($data['inherit'])) {
            $this->assertBinaryValue($path, $data['value'] ?? null);
        }
    }

    private function assertBinaryValue(string $path, mixed $value): void
    {
        if (!in_array($value, [0, 1, '0', '1'], true)) {
            throw new LocalizedException($path === InsecureContextBypass::XML_PATH
                ? __('Choose a valid value for the ALTCHA HTTP bypass.')
                : __('Choose a valid value for replacing the Magento image CAPTCHA.'));
        }
    }

    private function nativeAllowed(string $section): bool
    {
        $resource = $this->structure->getElement($section)->getData()['resource'] ?? null;
        return $resource !== null && $this->authorization->isAllowed($resource);
    }

    private function guardNativeFields(Config $config, string $section, array &$group): void
    {
        $scope = $this->scopeFlag($config);
        foreach (self::NATIVE_FIELDS as $field) {
            if (!isset($group['fields'][$field])) {
                continue;
            }
            $path = $section . '/captcha/' . $field;
            if (empty($this->structure->getElement($path)->getData()[$scope])) {
                throw new LocalizedException(__('These Magento CAPTCHA settings are unavailable in this configuration scope.'));
            }
            if ($this->isLocked($config, $path)) {
                unset($group['fields'][$field]);
            }
        }
    }

    private function scopeFlag(Config $config): string
    {
        if ($config->getStore() || in_array($config->getScope(), ['store', 'stores'], true)) {
            return 'showInStore';
        }
        if ($config->getWebsite() || in_array($config->getScope(), ['website', 'websites'], true)) {
            return 'showInWebsite';
        }
        return 'showInDefault';
    }

    private function isLocked(Config $config, string $path): bool
    {
        if ($this->settingChecker->isReadOnly($path, 'default')) {
            return true;
        }
        if ($this->scopeFlag($config) === 'showInWebsite') {
            $website = $this->storeManager->getWebsite($config->getWebsite() ?: $config->getScopeCode());
            return $this->settingChecker->isReadOnly($path, 'websites', $website->getCode());
        }
        return false;
    }
}
