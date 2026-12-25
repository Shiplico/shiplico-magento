<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Model;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Status\History;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\OrderSender;
use Shiplico\Connector\Model\ResourceModel\Queue;
use Shiplico\Connector\Model\Settings;
use Shiplico\Connector\Test\Unit\FakeShiplico;

class OrderSenderTest extends TestCase
{
    private const SEND_AT = '2026-12-25 10:00:00';

    private const PROBLEM = [
        'code' => 'phone_missing',
        'field' => 'Phone',
        'expected' => 'A number',
        'action' => 'Add the number.',
        'blocking' => true,
    ];

    private FakeShiplico $shiplico;

    private Queue&MockObject $queue;

    private bool $isWaiting = true;

    private string $key = 'test-key';

    /** @var list<string> */
    private array $comments = [];

    protected function setUp(): void
    {
        $this->shiplico = new FakeShiplico();
        $this->queue = $this->createMock(Queue::class);
    }

    public function testSendsTheOrder(): void
    {
        $this->queue->expects(self::once())->method('finish')->with(7, self::SEND_AT);
        $this->send();

        self::assertSame(
            [['method' => 'PUT', 'path' => '/orders/7', 'body' => ['reference' => '000000007']]],
            $this->shiplico->calls
        );
        self::assertSame([], $this->comments);
    }

    public function testDoesNotSendAnOrderThatNoLongerWaits(): void
    {
        $this->isWaiting = false;
        $this->queue->expects(self::once())->method('finish');
        $this->send();

        self::assertSame([], $this->shiplico->calls);
    }

    public function testDoesNothingWithoutAKey(): void
    {
        $this->key = '';
        $this->queue->expects(self::once())->method('finish');
        $this->send();

        self::assertSame([], $this->shiplico->calls);
    }

    public function testWritesTheProblemsInAComment(): void
    {
        $this->shiplico->problems = [self::PROBLEM, ['code' => 'address_long', 'blocking' => false] + self::PROBLEM];
        $this->queue->expects(self::once())->method('saveProblems')->with(7, 'phone_missing');
        $this->send();

        self::assertSame(
            ["Shiplico needs a correction before the shipment:\n- Phone: Add the number."],
            $this->comments
        );
    }

    public function testWritesTheSameProblemsOnce(): void
    {
        $this->shiplico->problems = [self::PROBLEM];
        $this->queue->expects(self::never())->method('saveProblems');
        $this->send(problems: 'phone_missing');

        self::assertSame([], $this->comments);
    }

    public function testAcceptsThatTheOrderAlreadyHasALabel(): void
    {
        $this->shiplico->statuses = [409];
        $this->queue->expects(self::once())->method('finish');
        $this->send();

        self::assertSame([], $this->comments);
    }

    public function testTriesAgainLater(): void
    {
        $this->shiplico->statuses = [503, 503, 503];
        $this->queue->expects(self::once())->method('delay')->with(7, 2, 300);
        $this->queue->expects(self::never())->method('finish');
        $this->send(attempts: 1);
    }

    /**
     * @param list<int> $statuses
     */
    #[DataProvider('failures')]
    public function testExplainsWhyTheOrderDidNotLeave(array $statuses, int $attempts): void
    {
        $this->shiplico->statuses = $statuses;
        $this->queue->expects(self::never())->method('delay');
        $this->queue->expects(self::once())->method('finish');
        $this->send($attempts);

        self::assertCount(1, $this->comments);
        self::assertStringStartsWith('The order did not reach Shiplico.', $this->comments[0]);
    }

    /**
     * @return iterable<string, array{list<int>, int}>
     */
    public static function failures(): iterable
    {
        yield 'field refused' => [[422], 0];
        yield 'last attempt' => [[503, 503, 503], 5];
    }

    private function send(int $attempts = 0, string $problems = ''): void
    {
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn('7');
        $order->method('addCommentToStatusHistory')->willReturnCallback(function (string $comment): History {
            $this->comments[] = $comment;

            return $this->createStub(History::class);
        });
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('get')->willReturn($order);
        $describer = $this->createStub(OrderDescriber::class);
        $describer->method('isWaiting')->willReturn($this->isWaiting);
        $describer->method('describe')->willReturn(['reference' => '000000007']);
        $settings = $this->createStub(Settings::class);
        $settings->method('getApiKey')->willReturn($this->key);
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');

        (new OrderSender(
            $orders,
            $this->createStub(OrderStatusHistoryRepositoryInterface::class),
            $describer,
            $settings,
            new ClientFactory($locale, $this->shiplico),
            $this->queue
        ))->send([
            'order_id' => '7',
            'attempts' => (string) $attempts,
            'send_at' => self::SEND_AT,
            'problems' => $problems,
        ]);
    }
}
