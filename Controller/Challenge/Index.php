<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Controller\Challenge;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Del001\SelfHostedCaptcha\Model\ChallengeGenerator;
use Del001\SelfHostedCaptcha\Model\ChallengeFormRegistry;
use Del001\SelfHostedCaptcha\Model\IssuanceLimiter;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly JsonFactory $jsonFactory,
        private readonly ChallengeGenerator $challengeGenerator,
        private readonly LoggerInterface $logger,
        private readonly ChallengeFormRegistry $formRegistry,
        private readonly IssuanceLimiter $issuanceLimiter
    ) {
    }

    public function execute(): Json
    {
        $result =
            $this->jsonFactory->create();

        $result->setHeader(
            'Cache-Control',
            'no-store, no-cache, must-revalidate, max-age=0',
            true
        );

        $result->setHeader(
            'Pragma',
            'no-cache',
            true
        );

        $rawFormId = $this->request->getParam('form_id', '');
        $formId = is_string($rawFormId) ? trim($rawFormId) : '';

        if (!preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $formId)) {
            $result->setHttpResponseCode(
                400
            );

            return $result->setData([
                'error' =>
                    'Invalid CAPTCHA form ID.'
            ]);
        }

        try {
            if (!$this->formRegistry->supportsAltcha($formId)) {
                $result->setHttpResponseCode(400);
                return $result->setData(['error' => 'Invalid CAPTCHA form ID.']);
            }

            // Only the server-provided address is trusted. Configure the web
            // server's trusted proxy handling rather than trusting HTTP headers.
            $address = $this->request->getServerValue('REMOTE_ADDR');
            $retryAfter = $this->issuanceLimiter->reserve(is_string($address) ? $address : '');
            if ($retryAfter > 0) {
                $result->setHttpResponseCode(429);
                $result->setHeader('Retry-After', (string) $retryAfter, true);
                return $result->setData(['error' => 'Too many CAPTCHA requests. Please retry.']);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('ALTCHA issuance protection unavailable.', ['exception' => $exception]);
            $result->setHttpResponseCode(503);
            $result->setHeader('Retry-After', '5', true);
            return $result->setData(['error' => 'CAPTCHA temporarily unavailable.']);
        }

        // A reserved attempt is charged even if generation or storage fails.
        try {
            return $result->setData(
                $this->challengeGenerator
                    ->generate(
                        $formId
                    )
            );
        } catch (\Throwable $exception) {
            $this->logger->error(
                'ALTCHA challenge generation failed.',
                [
                    'exception' =>
                        $exception
                ]
            );

            $result->setHttpResponseCode(
                500
            );

            return $result->setData([
                'error' =>
                    'Unable to generate CAPTCHA challenge.'
            ]);
        }
    }
}
