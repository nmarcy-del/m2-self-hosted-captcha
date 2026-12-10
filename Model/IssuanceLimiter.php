<?php

declare(strict_types=1);

namespace Del001\SelfHostedCaptcha\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Lock\LockManagerInterface;

/**
 * Bound public challenge issuance before cryptographic work. One bounded record
 * and one lock per installation, independent of client/form/website cardinality.
 */
class IssuanceLimiter
{
    private const STATE_KEY = 'del001_altcha_issue_budget_v1';
    private const WINDOW_SECONDS = 60;
    private const MAX_GLOBAL_LIMIT = 2000;
    private const MAX_STATE_BYTES = 200000;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly LockManagerInterface $lockManager,
        private readonly SecretProvider $secretProvider,
        private readonly int $clientLimit = 30,
        private readonly int $globalLimit = 600
    ) {
        if ($clientLimit < 1 || $globalLimit < $clientLimit || $globalLimit > self::MAX_GLOBAL_LIMIT) {
            throw new \InvalidArgumentException('Invalid CAPTCHA issuance limits.');
        }
    }

    /** Return zero for a reservation, or a positive retry delay in seconds. */
    public function reserve(string $address): int
    {
        $client = $this->clientKey($address);

        // Do not hold application workers waiting for a contested quota lock.
        if (!$this->lockManager->lock(self::STATE_KEY, 0)) {
            return 1;
        }

        try {
            $now = time();
            $window = intdiv($now, self::WINDOW_SECONDS);
            $state = $this->loadState($window);
            $count = $state['clients'][$client] ?? 0;

            if ($state['total'] >= $this->globalLimit || $count >= $this->clientLimit) {
                return self::WINDOW_SECONDS - ($now % self::WINDOW_SECONDS);
            }

            ++$state['total'];
            $state['clients'][$client] = $count + 1;
            if ($this->cache->save(
                json_encode($state, JSON_THROW_ON_ERROR),
                self::STATE_KEY,
                [],
                self::WINDOW_SECONDS + 5
            ) !== true) {
                throw new \RuntimeException('Unable to reserve CAPTCHA issuance budget.');
            }
        } finally {
            if (!$this->lockManager->unlock(self::STATE_KEY)) {
                throw new \RuntimeException('Unable to release CAPTCHA issuance lock.');
            }
        }

        return 0;
    }

    private function clientKey(string $address): string
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            throw new \RuntimeException('Missing or invalid client network address.');
        }

        $packed = inet_pton($address);
        if ($packed === false) {
            throw new \RuntimeException('Unable to normalize client network address.');
        }
        // Normalize IPv4-mapped IPv6 to the same IPv4 identity.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            $packed = substr($packed, 12);
        }
        // Limit IPv6 by /64, rather than by individually rotated addresses.
        $network = strlen($packed) === 4 ? 'v4:' . $packed : 'v6:' . substr($packed, 0, 8);

        return $this->secretProvider->getIssuanceClientKey($network);
    }

    /** @return array{window: int, total: int, clients: array<string, int>} */
    private function loadState(int $window): array
    {
        $stored = $this->cache->load(self::STATE_KEY);
        if ($stored === false) {
            return ['window' => $window, 'total' => 0, 'clients' => []];
        }
        if (!is_string($stored) || strlen($stored) > self::MAX_STATE_BYTES) {
            throw new \RuntimeException('Invalid CAPTCHA issuance budget.');
        }
        $state = json_decode($stored, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($state) || !is_int($state['window'] ?? null) || $state['window'] > $window) {
            throw new \RuntimeException('Invalid CAPTCHA issuance window.');
        }
        if ($state['window'] < $window) {
            return ['window' => $window, 'total' => 0, 'clients' => []];
        }
        if (!is_int($state['total'] ?? null) || $state['total'] < 0 || $state['total'] > self::MAX_GLOBAL_LIMIT
            || !is_array($state['clients'] ?? null) || count($state['clients']) > $state['total']) {
            throw new \RuntimeException('Invalid CAPTCHA issuance counters.');
        }
        $total = 0;
        foreach ($state['clients'] as $key => $count) {
            if (!is_string($key) || !preg_match('/\A[a-f0-9]{64}\z/', $key)
                || !is_int($count) || $count < 1 || $count > self::MAX_GLOBAL_LIMIT) {
                throw new \RuntimeException('Invalid CAPTCHA client counter.');
            }
            $total += $count;
        }
        if ($total !== $state['total']) {
            throw new \RuntimeException('Inconsistent CAPTCHA issuance counters.');
        }

        return ['window' => $window, 'total' => $total, 'clients' => $state['clients']];
    }
}
