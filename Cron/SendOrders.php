<?php

declare(strict_types=1);

namespace Shiplico\Connector\Cron;

use Psr\Log\LoggerInterface;
use Shiplico\Connector\Model\OrderSender;
use Shiplico\Connector\Model\ResourceModel\Queue;

class SendOrders
{
    private const LIMIT = 50;

    public function __construct(
        private readonly Queue $queue,
        private readonly OrderSender $sender,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->queue->getDue(self::LIMIT) as $row) {
            try {
                $this->sender->send($row);
            } catch (\Exception $exception) {
                // One order must not stop the others.
                $this->logger->error($exception->getMessage(), ['exception' => $exception]);
                $this->queue->finish((int) $row['order_id'], $row['send_at']);
            }
        }
    }
}
