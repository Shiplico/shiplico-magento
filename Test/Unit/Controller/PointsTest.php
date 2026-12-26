<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Controller;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Controller\Pickup\Points;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\PickupPoints;
use Shiplico\Connector\Model\ResourceModel\PickupChoice;
use Shiplico\Connector\Model\ResourceModel\Queue;
use Shiplico\Connector\Model\Settings;
use Shiplico\Connector\Test\Unit\FakeShiplico;

class PointsTest extends TestCase
{
    private const LABEL = 'Corner Shop, 8 Test Street, 78701 Austin';

    private FakeShiplico $shiplico;

    /** @var array{point: string, network: string, label: string}|null */
    private ?array $choice = null;

    private bool $canShip = true;

    private bool $isPaid = true;

    /** @var list<int> */
    private array $queued = [];

    protected function setUp(): void
    {
        $this->shiplico = new FakeShiplico();
    }

    public function testTheBuyerSeesThePointsOfTheDeliveryMode(): void
    {
        $answer = $this->ask();

        self::assertSame(['choice', '78701', null], [$answer['status'], $answer['postalCode'], $answer['chosen']]);
        self::assertSame('8 Test Street, 78701 Austin', $answer['points'][0]['address']);
        self::assertSame(
            'deliveryMode=Pickup&country=US&postalCode=78701&city=Austin&weight=454',
            str_replace('%20', '+', $this->shiplico->queries[0])
        );
    }

    public function testASearchElsewhereForgetsTheCityOfTheOrder(): void
    {
        self::assertSame('10001', $this->ask(typed: '10001')['postalCode']);
        self::assertStringNotContainsString('city=', $this->shiplico->queries[0]);
    }

    public function testAHomeDeliveryShowsNothing(): void
    {
        $this->shiplico->statuses = [404];

        self::assertSame(['status' => 'none'], $this->ask());
    }

    public function testAShippedOrderShowsNothing(): void
    {
        $this->canShip = false;

        self::assertSame(['status' => 'none'], $this->ask());
        self::assertSame([], $this->shiplico->calls);
    }

    #[DataProvider('wrongOrders')]
    public function testNobodyReadsTheOrderWithoutItsCode(string $order, ?string $code): void
    {
        $this->ask(status: 404, order: $order, code: $code);
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function wrongOrders(): iterable
    {
        yield 'no code' => ['7', null];
        yield 'wrong code' => ['7', 'other'];
        yield 'unknown order' => ['8', 'code7'];
    }

    public function testTheChoiceGoesToShiplico(): void
    {
        self::assertSame(['chosen' => self::LABEL], $this->ask('066974'));
        $call = $this->shiplico->calls[1];
        self::assertSame(['PUT', '/orders/7'], [$call['method'], $call['path']]);
        self::assertSame('mondial_relay', $this->choice['network'] ?? null);
    }

    public function testAnUnpaidOrderKeepsTheChoiceForLater(): void
    {
        $this->isPaid = false;
        $this->ask('066974');

        self::assertCount(1, $this->shiplico->calls);
        self::assertSame('066974', $this->choice['point'] ?? null);
    }

    /**
     * @param list<int> $statuses
     */
    #[DataProvider('refusals')]
    public function testARefusedChoiceIsNotSaved(string $point, array $statuses, int $status): void
    {
        $this->shiplico->statuses = $statuses;
        $this->ask($point, $status);

        self::assertNull($this->choice);
    }

    /**
     * @return iterable<string, array{string, list<int>, int}>
     */
    public static function refusals(): iterable
    {
        yield 'unknown point' => ['000001', [], 422];
        yield 'label already created' => ['066974', [200, 409], 409];
        yield 'no answer' => ['066974', [503, 503, 503], 503];
    }

    public function testTheChoiceStaysWhenShiplicoDoesNotAnswer(): void
    {
        $this->shiplico->statuses = [200, 503, 503, 503];
        $this->ask('066974');

        self::assertSame([7], $this->queued);
        self::assertNotNull($this->choice);
    }

    /**
     * @return array<string, mixed>
     */
    private function ask(
        ?string $point = null,
        int $status = 200,
        ?string $typed = null,
        string $order = '7',
        ?string $code = 'code7'
    ): array {
        $request = $this->createStub(HttpRequest::class);
        $request->method('isPost')->willReturn($point !== null);
        $request->method('getContent')->willReturn(json_encode(['point' => $point], JSON_THROW_ON_ERROR));
        $request->method('getParam')->willReturnCallback(
            static fn (string $name): ?string => ['order' => $order, 'code' => $code, 'postalCode' => $typed][$name]
        );

        $data = [];
        $result = $this->createMock(Json::class);
        $result->expects(self::once())->method('setHttpResponseCode')->with($status)->willReturnSelf();
        $result->method('setHeader')->willReturnSelf();
        $result->method('setData')->willReturnCallback(static function (array $given) use (&$data, $result): Json {
            $data = $given;

            return $result;
        });
        $results = $this->createStub(JsonFactory::class);
        $results->method('create')->willReturn($result);

        (new Points($request, $results, $this->createOrders(), $this->createPoints()))->execute();

        return $data;
    }

    private function createOrders(): OrderRepositoryInterface
    {
        $address = $this->createStub(Address::class);
        $address->method('getPostcode')->willReturn('78701');
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn('7');
        $order->method('getProtectCode')->willReturn('code7');
        $order->method('canShip')->willReturn($this->canShip);
        $order->method('getShippingAddress')->willReturn($address);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('get')->willReturnCallback(
            static fn (int $id): Order => $id === 7 ? $order : throw new NoSuchEntityException()
        );

        return $orders;
    }

    private function createPoints(): PickupPoints
    {
        $describer = $this->createStub(OrderDescriber::class);
        $describer->method('isWaiting')->willReturn($this->isPaid);
        $describer->method('describe')->willReturn([
            'reference' => '000000007',
            'deliveryMode' => 'Pickup',
            'weight' => '1',
            'weightUnit' => 'lb',
            'recipient' => ['postalCode' => '78701', 'city' => 'Austin', 'country' => 'US'],
        ]);
        $settings = $this->createStub(Settings::class);
        $settings->method('getApiKey')->willReturn('test-key');
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $choices = $this->createStub(PickupChoice::class);
        $choices->method('find')->willReturnCallback(fn (): ?array => $this->choice);
        $choices->method('replace')->willReturnCallback(function (int $orderId, ?array $choice): void {
            $this->choice = $choice;
        });
        $queue = $this->createStub(Queue::class);
        $queue->method('add')->willReturnCallback(function (int $orderId): void {
            $this->queued[] = $orderId;
        });

        return new PickupPoints($describer, $settings, new ClientFactory($locale, $this->shiplico), $choices, $queue);
    }
}
