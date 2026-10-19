<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Controller\Challenge;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Del001\SelfHostedCaptcha\Model\ChallengeGenerator;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly ChallengeGenerator $challengeGenerator,
        private readonly LoggerInterface $logger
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

        $formId =
            trim(
                (string) $this->request
                    ->getParam(
                        'form_id',
                        ''
                    )
            );

        if (
            !preg_match(
                '/^[A-Za-z0-9_-]{1,128}$/',
                $formId
            )
        ) {
            $result->setHttpResponseCode(
                400
            );

            return $result->setData([
                'error' =>
                    'Invalid CAPTCHA form ID.'
            ]);
        }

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
