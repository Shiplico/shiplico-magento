<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Shiplico\Connector\Model\ResourceModel\Queue;
use Shiplico\Exception\ConflictException;

/**
 * Sends one order of the queue.
 */
class OrderSender
{
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderDescriber $describer,
        private readonly Settings $settings,
        private readonly ClientFactory $clients,
        private readonly Queue $queue
    ) {
    }

    /**
     * @param array{order_id: string, attempts: string, send_at: string, problems: string} $row
     */
    public function send(array $row): void
    {
        /** @var Order $order */
        $order = $this->orders->get((int) $row['order_id']);
        $orderId = (int) $order->getEntityId();
        $key = $this->settings->getApiKey(ScopeInterface::SCOPE_STORE, $order->getStoreId());
        if ($key === '' || !$this->describer->isWaiting($order)) {
            $this->queue->finish($orderId, $row['send_at']);

            return;
        }

        try {
            $this->clients->create($key)->orders->send((string) $orderId, $this->describer->describe($order));
        } catch (ConflictException) {
            // The order is in a batch or has a label in Shiplico, so the change comes too late.
            $this->queue->finish($orderId, $row['send_at']);

            return;
        }

        $this->queue->finish($orderId, $row['send_at']);
    }
}
