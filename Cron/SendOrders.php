<?php

declare(strict_types=1);

namespace Shiplico\Connector\Cron;

use Shiplico\Connector\Model\OrderSender;
use Shiplico\Connector\Model\ResourceModel\Queue;

class SendOrders
{
    private const LIMIT = 50;

    public function __construct(
        private readonly Queue $queue,
        private readonly OrderSender $sender
    ) {
    }

    public function execute(): void
    {
        foreach ($this->queue->getDue(self::LIMIT) as $row) {
            $this->sender->send($row);
        }
    }
}
