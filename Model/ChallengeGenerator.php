<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use Magento\Framework\App\CacheInterface;

class ChallengeGenerator
{
    private const CHALLENGE_TTL = 120;

    private const CACHE_GRACE = 30;

    private const CACHE_PREFIX =
        'del001_altcha_';

    public function __construct(
        private readonly SecretProvider $secretProvider,
        private readonly CacheInterface $cache
    ) {
    }

    public function generate(
        string $formId
    ): array {
        $algorithm =
            new Pbkdf2();

        $altcha =
            new Altcha(
                hmacSignatureSecret:
                $this->secretProvider
                    ->getSignatureSecret(
                        $formId
                    ),
                hmacKeySignatureSecret:
                $this->secretProvider
                    ->getKeySignatureSecret(
                        $formId
                    )
            );

        $challenge =
            $altcha->createChallenge(
                new CreateChallengeOptions(
                    algorithm: $algorithm,
                    cost: 5000,
                    counter: random_int(
                        5000,
                        10000
                    ),
                    data: [
                        'formId' => $formId
                    ],
                    expiresAt:
                    time()
                    + self::CHALLENGE_TTL
                )
            );

        if (
            !is_string($challenge->signature)
            || $challenge->signature === ''
        ) {
            throw new \RuntimeException(
                'ALTCHA challenge signature is missing.'
            );
        }

        if ($this->cache->save(
            $formId,
            $this->getCacheKey($challenge->signature),
            [],
            self::CHALLENGE_TTL + self::CACHE_GRACE
        ) !== true) {
            throw new \RuntimeException('Unable to store ALTCHA challenge.');
        }

        return $challenge->toArray();
    }

    private function getCacheKey(
        string $signature
    ): string {
        return self::CACHE_PREFIX
            . substr(
                hash(
                    'sha256',
                    $signature
                ),
                0,
                40
            );
    }
}
