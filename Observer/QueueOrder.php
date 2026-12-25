<?php

declare(strict_types=1);

namespace Shiplico\Connector\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\ResourceModel\Queue;

/**
 * Puts an order in the queue when it is paid or corrected, so the checkout never waits for Shiplico.
 */
class QueueOrder implements ObserverInterface
{
    public function __construct(
        private readonly Queue $queue,
        private readonly OrderDescriber $describer
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if ($order instanceof Order && !$this->describer->isWaiting($order)) {
            return;
        }

        // The correction of an address only gives the identifier of the order.
        $orderId = $order instanceof Order ? $order->getEntityId() : $observer->getEvent()->getData('order_id');
        $this->queue->add((int) $orderId);
    }
}
