<?php

declare(strict_types=1);

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Composer\InstalledVersions;

// Standalone loopback-only fixture, never deploy this router into Magento.
function fixtureError(string $message): never
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . "\n");
        exit(2);
    }
    http_response_code(500);
    exit($message);
}

$autoload = getenv('DEL001_WIDGET_SDK_AUTOLOAD');
$secret = getenv('DEL001_WIDGET_TEST_SECRET');
$assets = getenv('DEL001_WIDGET_TEST_ASSETS');
if (!$autoload || !$secret || !$assets || !is_file($autoload)) {
    fixtureError('Missing isolated fixture configuration');
}
require $autoload;
$package = 'altcha-org/altcha';
$installPath = class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($package)
    ? InstalledVersions::getInstallPath($package) : null;
$sourcePath = $installPath ? $installPath . '/src/Altcha.php' : null;
$source = $sourcePath && is_file($sourcePath) ? file_get_contents($sourcePath) : false;
if (!$installPath || InstalledVersions::getVersion($package) !== '2.4.0.0'
    || InstalledVersions::getReference($package) !== '4de2c0c2909a567428ca566a749af23ddffa58e2'
    || !is_string($source)
    || sha1('blob ' . strlen($source) . "\0" . $source) !== 'ac36f1acee592a7651ab968e880e5014a7197f0b') {
    fixtureError('Unexpected ALTCHA SDK identity');
}
if (PHP_SAPI === 'cli') {
    echo "SDK identity verified\n";
    exit(0);
}

header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; worker-src 'self'; connect-src 'self'; img-src 'self'; font-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$files = [
    '/altcha.js' => 'application/javascript',
    '/altcha.css' => 'text/css',
    '/pbkdf2.js' => 'application/javascript',
    '/init.js' => 'application/javascript',
    '/prototype-246.js' => 'application/javascript',
    '/prototype-249.js' => 'application/javascript',
];
if ($method === 'GET' && isset($files[$path])) {
    header('Content-Type: ' . $files[$path]);
    readfile($assets . $path);
    exit;
}

if ($method === 'GET' && $path === '/favicon.ico') {
    http_response_code(204);
    exit;
}

$formId = 'user_login';
$altcha = new Altcha(
    hmacSignatureSecret: hash_hmac('sha256', 'signature:' . $formId, $secret),
    hmacKeySignatureSecret: hash_hmac('sha256', 'key:' . $formId, $secret)
);
if ($method === 'GET' && $path === '/challenge') {
    header('Content-Type: application/json');
    if (($_GET['form_id'] ?? null) !== $formId) {
        http_response_code(400);
        exit('{}');
    }
    $challenge = $altcha->createChallenge(new CreateChallengeOptions(
        algorithm: new Pbkdf2(),
        cost: 5000,
        counter: random_int(5000, 10000),
        data: ['formId' => $formId],
        expiresAt: time() + 120
    ));
    echo json_encode($challenge->toArray(), JSON_THROW_ON_ERROR);
    exit;
}
if ($method === 'POST' && $path === '/verify') {
    header('Content-Type: application/json');
    $accepted = false;
    try {
        $input = $_POST['captcha'][$formId] ?? null;
        if (is_string($input) && strlen($input) <= 32768) {
            $decoded = base64_decode($input, true);
            if ($decoded !== false) {
                $payload = json_decode($decoded, true, 32, JSON_THROW_ON_ERROR);
                if (is_array($payload) && ($payload['challenge']['parameters']['data']['formId'] ?? null) === $formId) {
                    $result = $altcha->verifySolution(new VerifySolutionOptions(
                        payload: $payload,
                        algorithm: new Pbkdf2()
                    ));
                    $accepted = $result->verified && !$result->expired;
                }
            }
        }
    } catch (Throwable) {
        $accepted = false;
    }
    http_response_code($accepted ? 200 : 422);
    echo json_encode(['verified' => $accepted], JSON_THROW_ON_ERROR);
    exit;
}
if ($method !== 'GET' || !in_array($path, ['/', '/witness'], true)) {
    http_response_code(404);
    exit('Unknown fixture route');
}
$profile = $_GET['prototype'] ?? 'none';
if (!in_array($profile, ['none', '246', '249'], true)) {
    http_response_code(400);
    exit('Unknown fixture profile');
}
$withWidget = $path === '/';
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Del001 isolated widget CSP fixture</title>
    <?php if ($withWidget): ?>
    <link rel="stylesheet" href="/altcha.css">
    <?php endif; ?>
    <?php if ($profile === '246'): ?>
    <script src="/prototype-246.js"></script>
    <?php elseif ($profile === '249'): ?>
    <script src="/prototype-249.js"></script>
    <?php endif; ?>
    <?php if ($withWidget): ?>
    <script type="module" src="/init.js"></script>
    <?php endif; ?>
</head>
<body>
<?php if ($withWidget): ?>
<form method="post" action="/verify">
    <altcha-widget challenge="/challenge?form_id=user_login" name="captcha[user_login]"
        auto="onsubmit" display="standard" workers="2"></altcha-widget>
    <button type="submit">Submit fixture</button>
</form>
<?php endif; ?>
</body>
</html>
