<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Framework\App\CacheInterface;
use Shiplico\DeliveryMode;
use Shiplico\Exception\ExceptionInterface;

/**
 * Keeps a copy of the delivery modes, so the checkout does not wait for Shiplico.
 */
class DeliveryModes
{
    private const KEY = 'shiplico_delivery_modes_';
    private const MAX_AGE = 86400;
    private const RETRY_DELAY = 300;

    /** The largest time that every cache of Magento accepts. */
    private const LIFETIME = 2592000;

    public function __construct(
        private readonly ClientFactory $clients,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Gives the modes that the merchant offers at the checkout.
     *
     * When the API does not answer, the checkout keeps the old modes.
     *
     * @return list<DeliveryMode>
     *
     * @throws ExceptionInterface when there is no copy yet and the API does not answer
     */
    public function getAll(#[\SensitiveParameter] string $apiKey): array
    {
        $copy = json_decode((string) $this->cache->load($this->getKey($apiKey)), true);
        if ($copy && time() < $copy['expiresAt']) {
            return array_map(DeliveryMode::fromArray(...), $copy['modes']);
        }

        try {
            return $this->refresh($apiKey);
        } catch (ExceptionInterface $exception) {
            if (!$copy) {
                throw $exception;
            }
            $this->save($apiKey, $copy['modes'], self::RETRY_DELAY);

            return array_map(DeliveryMode::fromArray(...), $copy['modes']);
        }
    }

    /**
     * Reads the modes now.
     *
     * @return list<DeliveryMode>
     *
     * @throws ExceptionInterface
     */
    public function refresh(#[\SensitiveParameter] string $apiKey): array
    {
        $modes = $this->clients->create($apiKey)->deliveryModes->list();
        $this->save($apiKey, array_map(get_object_vars(...), $modes), self::MAX_AGE);

        return $modes;
    }

    /**
     * @param list<array<string, mixed>> $modes
     */
    private function save(string $apiKey, array $modes, int $age): void
    {
        $copy = json_encode(['modes' => $modes, 'expiresAt' => time() + $age], JSON_THROW_ON_ERROR);
        $this->cache->save($copy, $this->getKey($apiKey), [], self::LIFETIME);
    }

    /**
     * Two stores can have two shops in Shiplico.
     */
    private function getKey(string $apiKey): string
    {
        return self::KEY . hash('xxh128', $apiKey);
    }
}
