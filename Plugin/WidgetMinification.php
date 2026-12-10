<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Plugin;

use Magento\Framework\View\Asset\Minification;

/** Keep the qualified ESM/CSS/worker bytes and relative URLs intact. */
class WidgetMinification
{
    private const EXCLUDES = [
        'js' => '(?:^|/)Del001_SelfHostedCaptcha/altcha/3\.8\.0/(?:altcha|init|pbkdf2)\.js$',
        'css' => '(?:^|/)Del001_SelfHostedCaptcha/altcha/3\.8\.0/altcha\.css$',
    ];

    public function afterGetExcludes(
        Minification $subject,
        array $result,
        string $contentType
    ): array {
        $pattern = self::EXCLUDES[$contentType] ?? null;
        if ($pattern !== null && !in_array($pattern, $result, true)) {
            $result[] = $pattern;
        }
        return $result;
    }
}
