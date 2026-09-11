<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Lock\LockManagerInterface;

class ChallengeValidator
{
    private const CACHE_PREFIX =
        'del001_altcha_';

    private const LOCK_PREFIX =
        'del001_altcha_';

    private const MAX_PAYLOAD_LENGTH =
        32768;

    public function __construct(
        private readonly SecretProvider $secretProvider,
        private readonly CacheInterface $cache,
        private readonly LockManagerInterface $lockManager
    ) {
    }

    public function validate(
        string $payload,
        string $formId
    ): bool {
        if (
            $payload === ''
            || strlen($payload)
            > self::MAX_PAYLOAD_LENGTH
        ) {
            return false;
        }

        try {
            $decoded =
                base64_decode(
                    $payload,
                    true
                );

            if ($decoded === false) {
                return false;
            }

            $payloadData =
                json_decode(
                    $decoded,
                    true,
                    32,
                    JSON_THROW_ON_ERROR
                );

            if (!is_array($payloadData)) {
                return false;
            }

            $challenge =
                $payloadData['challenge']
                ?? null;

            if (!is_array($challenge)) {
                return false;
            }

            $signature =
                $challenge['signature']
                ?? null;

            $challengeData =
                $challenge['parameters']['data']
                ?? null;

            if (
                !is_string($signature)
                || $signature === ''
                || !is_array($challengeData)
                || (
                    $challengeData['formId']
                    ?? null
                ) !== $formId
            ) {
                return false;
            }

            $token =
                substr(
                    hash(
                        'sha256',
                        $signature
                    ),
                    0,
                    40
                );

            $cacheKey =
                self::CACHE_PREFIX
                . $token;

            $lockName =
                self::LOCK_PREFIX
                . $token;

            if (
                !$this->lockManager->lock(
                    $lockName,
                    1
                )
            ) {
                return false;
            }

            try {
                return $this->validateLocked(
                    $payloadData,
                    $signature,
                    $formId,
                    $cacheKey
                );
            } finally {
                $this->lockManager->unlock(
                    $lockName
                );
            }
        } catch (\Throwable) {
            return false;
        }
    }

    private function validateLocked(
        array $payloadData,
        string $signature,
        string $formId,
        string $cacheKey
    ): bool {
        $issuedFormId =
            $this->cache->load(
                $cacheKey
            );

        if (
            !is_string($issuedFormId)
            || !hash_equals(
                $issuedFormId,
                $formId
            )
        ) {
            return false;
        }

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

        $result =
            $altcha->verifySolution(
                new VerifySolutionOptions(
                    payload: $payloadData,
                    algorithm: new Pbkdf2()
                )
            );

        if (
            !$result->verified
            || $result->expired
        ) {
            return false;
        }

        $this->cache->remove(
            $cacheKey
        );

        return true;
    }
}
