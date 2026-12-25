<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\ResourceModel\Queue;
use Shiplico\Connector\Observer\QueueOrder;

class QueueOrderTest extends TestCase
{
    public function testQueuesAPaidOrder(): void
    {
        $this->observe(['order' => $this->order()], isWaiting: true, isQueued: true);
    }

    public function testIgnoresTheOtherOrders(): void
    {
        $this->observe(['order' => $this->order()], isWaiting: false, isQueued: false);
    }

    public function testQueuesAnOrderWithACorrectedAddress(): void
    {
        $this->observe(['order_id' => '7'], isWaiting: false, isQueued: true);
    }

    private function order(): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn('7');

        return $order;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function observe(array $data, bool $isWaiting, bool $isQueued): void
    {
        $describer = $this->createStub(OrderDescriber::class);
        $describer->method('isWaiting')->willReturn($isWaiting);
        $queue = $this->createMock(Queue::class);
        $queue->expects($isQueued ? self::once() : self::never())->method('add')->with(7);

        (new QueueOrder($queue, $describer))->execute(new Observer(['event' => new Event($data)]));
    }
}
