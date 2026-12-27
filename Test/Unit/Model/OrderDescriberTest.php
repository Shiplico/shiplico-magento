<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;
use Magento\Sales\Model\Order\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\DeliveryModes;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\ResourceModel\PickupChoice;
use Shiplico\Connector\Model\Settings;
use Shiplico\Connector\Test\Unit\FakeCache;
use Shiplico\Connector\Test\Unit\FakeShiplico;

class OrderDescriberTest extends TestCase
{
    private string $shippingMethod = 'flatrate_flatrate';

    /** @var array{point: string, network: string, label: string}|null */
    private ?array $choice = null;

    public function testDescribesTheOrder(): void
    {
        self::assertSame([
            'reference' => '000000007',
            'deliveryMode' => 'Flat Rate - Fixed',
            'weight' => '2.1',
            'weightUnit' => 'lb',
            'placedAt' => '2026-12-25T10:00:00+00:00',
            'recipient' => [
                'name' => 'Alix Example',
                'line1' => '1 Test Street',
                'line2' => 'Door 2 Floor 3',
                'postalCode' => '78701',
                'city' => 'Austin',
                'state' => 'TX',
                'country' => 'US',
                'phone' => '+15125550100',
                'email' => 'alix@example.com',
            ],
            'articles' => [
                ['name' => 'Soap', 'quantity' => 2, 'unitPrice' => 650]
                    + ['reference' => 'SOAP', 'weight' => 363, 'origin' => 'FR'],
                ['name' => 'Soap', 'quantity' => 2, 'unitPrice' => 650]
                    + ['reference' => 'SOAP', 'weight' => 113, 'origin' => 'FR'],
            ],
            'currency' => 'EUR',
            'shippingPrice' => 1290,
        ], $this->describe([$this->item(0.8), $this->item(0.25)]));
    }

    public function testUsesTheWeightUnitOfTheStore(): void
    {
        self::assertSame('kg', $this->describe([$this->item(1)], 'kgs')['weightUnit']);
    }

    public function testNeverInventsAWeight(): void
    {
        $data = $this->describe([$this->item(0.8), $this->item(0)]);

        self::assertArrayNotHasKey('weight', $data);
        self::assertArrayNotHasKey('weightUnit', $data);
    }

    public function testCountsAConfigurableProductOnce(): void
    {
        self::assertSame('1.6', $this->describe([$this->item(0.8), $this->item(0.8, dummy: true)])['weight']);
    }

    public function testIgnoresTheVirtualProducts(): void
    {
        self::assertSame('1.6', $this->describe([$this->item(0.8), $this->item(0, virtual: true)])['weight']);
    }

    public function testGivesTheNameOfTheDeliveryMode(): void
    {
        $this->shippingMethod = 'shiplico_' . FakeShiplico::MODE;
        self::assertSame('Tracked delivery', $this->describe([$this->item(1)])['deliveryMode']);

        $this->shippingMethod = 'shiplico_deleted';
        self::assertSame('Flat Rate - Fixed', $this->describe([$this->item(1)])['deliveryMode']);
    }

    public function testAddsThePointOfTheBuyer(): void
    {
        $this->choice = ['point' => '066974', 'network' => 'mondial_relay', 'label' => 'Corner Shop'];
        $data = $this->describe([$this->item(1)]);

        self::assertSame(['066974', 'mondial_relay'], [$data['pickupPoint'], $data['pickupNetwork']]);
    }

    public function testAnotherModuleCanAddAPickupPoint(): void
    {
        $events = $this->createMock(ManagerInterface::class);
        $events->expects(self::once())->method('dispatch')
            ->with('shiplico_order_described')
            ->willReturnCallback(static function (string $name, array $data): void {
                $data['data']->setData('pickupPoint', '012345');
            });

        self::assertSame('012345', $this->describe([$this->item(1)], events: $events)['pickupPoint']);
    }

    #[DataProvider('states')]
    public function testOnlyAPaidOrderWaitsForItsParcel(string $state, bool $canShip, bool $expected): void
    {
        $order = $this->createStub(Order::class);
        $order->method('getState')->willReturn($state);
        $order->method('canShip')->willReturn($canShip);

        self::assertSame($expected, $this->describer()->isWaiting($order));
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function states(): iterable
    {
        yield 'paid' => [Order::STATE_PROCESSING, true, true];
        yield 'not paid' => [Order::STATE_NEW, true, false];
        yield 'shipped or virtual' => [Order::STATE_PROCESSING, false, false];
    }

    /**
     * @param list<Item> $items
     *
     * @return array<string, mixed>
     */
    private function describe(array $items, string $unit = 'lbs', ?ManagerInterface $events = null): array
    {
        $address = $this->createStub(Address::class);
        $address->method('getFirstname')->willReturn('Alix');
        $address->method('getLastname')->willReturn('Example');
        $address->method('getStreet')->willReturn(['1 Test Street', 'Door 2', 'Floor 3']);
        $address->method('getPostcode')->willReturn('78701');
        $address->method('getCity')->willReturn('Austin');
        $address->method('getRegionCode')->willReturn('TX');
        $address->method('getCountryId')->willReturn('US');
        $address->method('getTelephone')->willReturn('+15125550100');

        $order = $this->createStub(Order::class);
        $order->method('getIncrementId')->willReturn('000000007');
        $order->method('getShippingDescription')->willReturn('Flat Rate - Fixed');
        $order->method('getData')->willReturnCallback(fn (): string => $this->shippingMethod);
        $order->method('getCreatedAt')->willReturn('2026-12-25 10:00:00');
        $order->method('getCustomerEmail')->willReturn('alix@example.com');
        $order->method('getShippingAddress')->willReturn($address);
        $order->method('getAllItems')->willReturn($items);
        $order->method('getOrderCurrencyCode')->willReturn('EUR');
        $order->method('getShippingAmount')->willReturn(15.0);
        $order->method('getShippingDiscountAmount')->willReturn(2.1);

        return $this->describer($unit, $events)->describe($order);
    }

    private function describer(string $unit = 'lbs', ?ManagerInterface $events = null): OrderDescriber
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($unit);

        $choices = $this->createStub(PickupChoice::class);
        $choices->method('find')->willReturn($this->choice);

        $settings = $this->createStub(Settings::class);
        $settings->method('getApiKey')->willReturn('test-key');
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');

        return new OrderDescriber(
            $config,
            $events ?? $this->createStub(ManagerInterface::class),
            $choices,
            $settings,
            new DeliveryModes(new ClientFactory($locale, new FakeShiplico()), new FakeCache())
        );
    }

    private function item(float $weight, bool $virtual = false, bool $dummy = false): Item
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturn('FR');

        $item = $this->createStub(Item::class);
        $item->method('getName')->willReturn('Soap');
        $item->method('getSku')->willReturn('SOAP');
        $item->method('getProduct')->willReturn($product);
        $item->method('getRowTotal')->willReturn(15.0);
        $item->method('getDiscountAmount')->willReturn(2.4);
        $item->method('getDiscountTaxCompensationAmount')->willReturn(0.4);
        $item->method('getWeight')->willReturn($weight);
        $item->method('getQtyOrdered')->willReturn(2.0);
        $item->method('getIsVirtual')->willReturn($virtual);
        $item->method('isDummy')->willReturn($dummy);

        return $item;
    }
}
