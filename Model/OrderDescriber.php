<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Sales\Model\Order;

/**
 * Describes an order of Magento in the format of the API of Shiplico.
 */
class OrderDescriber
{
    /**
     * Tells whether the order is paid and waits for its parcel.
     */
    public function isWaiting(Order $order): bool
    {
        return $order->getState() === Order::STATE_PROCESSING && $order->canShip();
    }

    /**
     * @return array{reference: string, ...}
     */
    public function describe(Order $order): array
    {
        return array_filter([
            'reference' => (string) $order->getIncrementId(),
            'deliveryMode' => mb_substr((string) $order->getShippingDescription(), 0, 120),
            'placedAt' => str_replace(' ', 'T', (string) $order->getCreatedAt()) . '+00:00',
        ], static fn (mixed $value): bool => $value !== null);
    }
}
