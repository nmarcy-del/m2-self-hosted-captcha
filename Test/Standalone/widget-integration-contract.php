<?php

declare(strict_types=1);

// Isolated template and minification contract; no native Magento bootstrap.
namespace Magento\Framework\View\Asset {
    class Minification {}
}
namespace {
    if (PHP_SAPI !== 'cli') { exit(2); }
    require dirname(__DIR__, 2) . '/Plugin/WidgetMinification.php';
    use Del001\SelfHostedCaptcha\Plugin\WidgetMinification;
    use Magento\Framework\View\Asset\Minification;

    $count = 0;
    function check(bool $condition, string $message): void {
        global $count;
        if (!$condition) { throw new \RuntimeException('FAIL: ' . $message); }
        ++$count;
        echo 'PASS: ' . $message . "\n";
    }
    $escaper = new class {
        public function escapeUrl(string $value): string {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        public function escapeHtmlAttr(string $value): string {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
    };
    $root = dirname(__DIR__, 2);
    foreach (['frontend' => 'Magento/luma', 'adminhtml' => 'Magento/backend'] as $area => $theme) {
        $block = new class($area, $theme) {
            public array $requests = [];
            public function __construct(private string $area, private string $theme) {}
            public function getFormId(): string { return 'user_login"<&'; }
            public function getChallengeUrl(): string { return '/shop/del001_captcha/challenge/index?form_id=user_login&x=1'; }
            public function getInputName(): string { return 'captcha[user_login"<&]'; }
            public function getViewFileUrl(string $asset): string {
                $this->requests[] = $asset;
                return '/shop/static/version123/' . $this->area . '/' . $this->theme . '/en_US/'
                    . str_replace('::', '/', $asset);
            }
        };
        ob_start();
        include $root . '/view/' . $area . '/templates/captcha.phtml';
        $html = ob_get_clean();
        $prefix = '/shop/static/version123/' . $area . '/' . $theme . '/en_US/Del001_SelfHostedCaptcha/altcha/3.8.0/';
        check($block->requests === [
            'Del001_SelfHostedCaptcha::altcha/3.8.0/altcha.css',
            'Del001_SelfHostedCaptcha::css/widget.css',
            'Del001_SelfHostedCaptcha::altcha/3.8.0/init.js',
        ], $area . ' exact asset repository calls');
        check(str_contains($html, 'rel="stylesheet"') && str_contains($html, 'href="' . $prefix . 'altcha.css"'), $area . ' versioned stylesheet');
        $widgetCss = str_replace('altcha/3.8.0/', 'css/widget.css', $prefix);
        check(str_contains($html, 'href="' . $widgetCss . '"'), $area . ' versioned module stylesheet');
        check(str_contains($html, 'type="module"') && str_contains($html, 'src="' . $prefix . 'init.js"'), $area . ' versioned ES module');
        check(substr_count($html, '<script') === 1 && substr_count($html, '<link') === 2, $area . ' one external script and two stylesheets per rendered block');
        check(!str_contains($html, 'js/altcha.js') && !str_contains($html, '<style') && !preg_match('/\son[a-z]+\s*=/i', $html), $area . ' no legacy asset or inline handler/style');
        check(str_contains($html, 'id="del001-altcha-user_login&quot;&lt;&amp;"'), $area . ' escaped widget ID');
        check(str_contains($html, 'challenge="/shop/del001_captcha/challenge/index?form_id=user_login&amp;x=1"'), $area . ' challenge route and query preserved');
        check(str_contains($html, 'name="captcha[user_login&quot;&lt;&amp;]"'), $area . ' native field name escaped');
        check(str_contains($html, 'auto="onsubmit"') && str_contains($html, 'display="standard"') && str_contains($html, 'workers="2"'), $area . ' qualified widget attributes');
    }
    $plugin = new WidgetMinification();
    $subject = new Minification();
    $existing = ['existing-pattern'];
    $js = $plugin->afterGetExcludes($subject, $existing, 'js');
    $css = $plugin->afterGetExcludes($subject, $existing, 'css');
    check(count($js) === 2 && $js[0] === $existing[0], 'JS exclusions are additive');
    check(count($css) === 2 && $css[0] === $existing[0], 'CSS exclusions are additive');
    check($plugin->afterGetExcludes($subject, $js, 'js') === $js, 'JS exclusion is idempotent');
    check($plugin->afterGetExcludes($subject, $css, 'css') === $css, 'CSS exclusion is idempotent');
    check($plugin->afterGetExcludes($subject, $existing, 'svg') === $existing, 'unrelated content type is untouched');
    // Same regex construction as Magento Minification::isExcluded (2.4.6 and 2.4.9).
    $matches = static fn (string $pattern, string $path): bool => preg_match('/' . str_replace('/', '\\/', $pattern) . '/', $path) === 1;
    foreach (['frontend/Magento/luma/en_US/', 'adminhtml/Magento/backend/fr_FR/'] as $prefix) {
        foreach (['init.js', 'altcha.js', 'pbkdf2.js'] as $file) {
            check($matches($js[1], $prefix . 'Del001_SelfHostedCaptcha/altcha/3.8.0/' . $file), $prefix . $file . ' excludes minification');
        }
        check($matches($css[1], $prefix . 'Del001_SelfHostedCaptcha/altcha/3.8.0/altcha.css'), $prefix . 'CSS excludes minification');
    }
    foreach (['Other_Module/altcha/3.8.0/init.js', 'Other_Del001_SelfHostedCaptcha/altcha/3.8.0/init.js',
        'Del001_SelfHostedCaptcha/altcha/3.8.1/init.js', 'Del001_SelfHostedCaptcha/altcha/3x8x0/init.js',
        'Del001_SelfHostedCaptcha/altcha/3.8.0/other.js', 'Del001_SelfHostedCaptcha/altcha/3.8.0/init.js.bak'] as $path) {
        check(!$matches($js[1], $path), 'no JS exclusion for ' . $path);
    }
    check(!$matches($css[1], 'Other_Module/altcha/3.8.0/altcha.css'), 'no exclusion for third-party CSS');
    echo "OK: $count template/minification checks (isolated doubles; native static deployment not tested).\n";
}
