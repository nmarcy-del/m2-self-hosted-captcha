<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Magento\Framework\App\DeploymentConfig;

class SecretProvider
{
    private const SIGNATURE_CONTEXT =
        'del001-self-hosted-captcha|signature|';

    private const KEY_SIGNATURE_CONTEXT =
        'del001-self-hosted-captcha|key-signature|';

    public function __construct(
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    public function getSignatureSecret(
        string $formId
    ): string {
        return hash_hmac(
            'sha256',
            self::SIGNATURE_CONTEXT . $formId,
            $this->getRootKey()
        );
    }

    public function getKeySignatureSecret(
        string $formId
    ): string {
        return hash_hmac(
            'sha256',
            self::KEY_SIGNATURE_CONTEXT . $formId,
            $this->getRootKey()
        );
    }

    /** Keyed, short-lived client identity; distinct from challenge signatures. */
    public function getIssuanceClientKey(string $network): string
    {
        return hash_hmac(
            'sha256',
            'del001-self-hosted-captcha|issuance-client|' . $network,
            $this->getRootKey()
        );
    }

    private function getRootKey(): string
    {
        $key =
            $this->deploymentConfig->get(
                'crypt/key'
            );

        if (!is_string($key) || $key === '') {
            throw new \RuntimeException(
                'Magento deployment crypt key is not configured.'
            );
        }

        return $key;
    }
}
