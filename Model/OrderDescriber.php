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
}
