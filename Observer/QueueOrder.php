<?php

declare(strict_types=1);

namespace Shiplico\Connector\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\ResourceModel\Queue;

/**
 * Puts an order in the queue when it is paid, so the checkout never waits for Shiplico.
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
        /** @var Order $order */
        $order = $observer->getEvent()->getData('order');
        if (!$this->describer->isWaiting($order)) {
            return;
        }

        $this->queue->add((int) $order->getEntityId());
    }
}
