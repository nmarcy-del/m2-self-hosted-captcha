<?php

declare(strict_types=1);

// Deliberately isolated test doubles. Never load this file in Magento.
// ALTCHA outcomes are simulated: this does not test its cryptography.
namespace Magento\Framework\App {
    interface CacheInterface {
        public function getFrontend();
        public function load($identifier);
        public function save($data, $identifier, $tags = [], $lifeTime = null);
        public function remove($identifier);
        public function clean($tags = []);
    }
    class DeploymentConfig {
        public function __construct(public mixed $key = 'test-only-key') {}
        public function get($path = null, $default = null) { return $this->key; }
    }
    class Area { public const AREA_ADMINHTML = "adminhtml"; }
    class State {
        public const MODE_DEVELOPER = 'developer';
        public const MODE_DEFAULT = 'default';
        public const MODE_PRODUCTION = 'production';
        public bool $fail = false;
        public string $area = "frontend";
        public bool $failArea = false;
        public function getAreaCode() {
            if ($this->failArea) { throw new \RuntimeException("area failure"); }
            return $this->area;
        }
        public function __construct(public string $mode = self::MODE_PRODUCTION) {}
        public function getMode() {
            if ($this->fail) { throw new \RuntimeException('mode failure'); }
            return $this->mode;
        }
    }
    interface RequestInterface { public function getParam($key, $default = null); }
}
namespace Magento\Framework\App\Config {
    interface ScopeConfigInterface {
        public const SCOPE_TYPE_DEFAULT = "default";
        public function isSetFlag($path, $scopeType = 'default', $scopeCode = null);
        public function getValue($path = null, $scopeType = 'default', $scopeCode = null);
    }
}
namespace Magento\Framework\App\Request {
    class Http implements \Magento\Framework\App\RequestInterface {
        public bool $fail = false;
        public mixed $address = '192.0.2.10';
        public array $server = [];
        public bool $post = false;
        public string $action = "";
        public function isPost() { return $this->post; }
        public function getFullActionName($delimiter = "_") {
            if ($this->fail) { throw new \RuntimeException("action failure"); }
            return $this->action;
        }
        public function getServerValue($name = null, $default = null) { return $name === 'REMOTE_ADDR' ? $this->address : ($this->server[$name] ?? $default); }
        public function __construct(public bool $secure = true, public mixed $parameter = '') {}
        public function isSecure() {
            if ($this->fail) { throw new \RuntimeException('request failure'); }
            return $this->secure;
        }
        public function getParam($key, $default = null) { return $this->parameter; }
    }
}
namespace Magento\Framework {
    interface ObjectManagerInterface { public function get($type); }
}
namespace Magento\Framework\Module {
    class Manager {
        public array $enabled = [];
        public bool $fail = false;
        public function isEnabled($moduleName) {
            if ($this->fail) { throw new \RuntimeException('module state unavailable'); }
            return $this->enabled[$moduleName] ?? false;
        }
    }
}
namespace Magento\Framework\Event {
    interface ConfigInterface { public function getObservers($eventName); }
    class Observer {
        public function __construct(public mixed $event = null) {}
        public function getEvent() { return $this->event; }
    }
}
namespace Magento\Captcha\Observer { class CheckUserLoginBackendObserver {} }
namespace Magento\Captcha\Model\Checkout { class ConfigProvider {} }
namespace Magento\Captcha\Controller\Refresh { class Index {} }
namespace Magento\Captcha\CustomerData { class Captcha {} }
namespace Magento\Framework\Lock {
    interface LockManagerInterface {
        public function lock(string $name, int $timeout = -1): bool;
        public function unlock(string $name): bool;
        public function isLocked(string $name): bool;
    }
}
namespace Magento\Framework\App\Action { interface HttpGetActionInterface {} }
namespace Magento\Framework\Controller\Result {
    class Json {
        public int $status = 200;
        public array $headers = [];
        public mixed $data = null;
        public function setHeader($name, $value, $replace = false) { $this->headers[$name] = $value; return $this; }
        public function setHttpResponseCode($status) { $this->status = $status; return $this; }
        public function setData($data) { $this->data = $data; return $this; }
    }
    class JsonFactory { public function create(array $data = []) { return new Json(); } }
}
namespace Psr\Log { interface LoggerInterface { public function error($message, array $context = []); } }
namespace Magento\Authorization\Model { interface UserContextInterface {} }
namespace Magento\Captcha\Helper { class Data { public const INPUT_NAME_FIELD_VALUE = 'captcha'; } }
namespace Magento\Captcha\Model\ResourceModel { class LogFactory {} }
namespace Magento\Framework\Math { class Random {} }
namespace Magento\Framework\Session { interface SessionManagerInterface {} }
namespace Magento\Captcha\Model {
    class DefaultModel {
        protected $formId;
        public bool $nativeRequired = true;
        public mixed $lastLogin = null;
        public function __construct($session, $captchaData, $resLogFactory, $formId, $random = null, $context = null) {
            $this->formId = $formId;
        }
        public int $nativeGenerationCalls = 0;
        public array $nativeValidationCalls = [];
        public function generate() { ++$this->nativeGenerationCalls; return 'native-image'; }
        public function isRequired($login = null) { $this->lastLogin = $login; return $this->nativeRequired; }
        public function isCorrect($word) { $this->nativeValidationCalls[] = $word; return $word === 'native-image-word'; }
        public function getBlockName() { return \Magento\Captcha\Block\Captcha\DefaultCaptcha::class; }
    }
}
namespace Magento\Framework\View\Element\Template { class Context {} }
namespace Magento\Framework { interface UrlInterface { public const URL_TYPE_LINK = 'link'; } }
namespace Magento\Store\Model { interface StoreManagerInterface {} }
namespace Magento\Captcha\Block\Captcha {
    class DefaultCaptcha {
        protected $_template;
        public function __construct($context, $captchaData, $data = []) { $this->formId = $data["form_id"] ?? "user_login"; }
        public string $formId;
        public function getFormId() { return $this->formId; }
        protected function _toHtml() { return 'native captcha rendering'; }
        public function toHtml() { return $this->_toHtml(); }
    }
}
namespace AltchaOrg\Altcha\Algorithm { class Pbkdf2 {} }
namespace AltchaOrg\Altcha {
    class CreateChallengeOptions {
        public function __construct(public $algorithm, public $cost, public $counter, public $data, public $expiresAt) {}
    }
    class VerifySolutionOptions {
        public function __construct(public $payload, public $algorithm) {}
    }
    class Altcha {
        public static bool $verified = true;
        public static bool $expired = false;
        public static bool $fail = false;
        public static bool $unsigned = false;
        public static int $verifyCalls = 0;
        public static int $createCalls = 0;
        public function __construct(public $hmacSignatureSecret, public $hmacKeySignatureSecret) {}
        public function createChallenge(CreateChallengeOptions $options) {
            ++self::$createCalls;
            return new class($options, self::$unsigned ? '' : 'synthetic-signature') {
                public function __construct(public $options, public $signature) {}
                public function toArray() { return ['signature' => $this->signature, 'parameters' => ['data' => $this->options->data]]; }
            };
        }
        public function verifySolution(VerifySolutionOptions $options) {
            ++self::$verifyCalls;
            if (self::$fail) { throw new \RuntimeException('verification failure'); }
            return (object) ['verified' => self::$verified, 'expired' => self::$expired];
        }
    }
}
