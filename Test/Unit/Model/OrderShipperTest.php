<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\ShipmentTrackCreationInterfaceFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\ShipOrderInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment\TrackCreation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\OrderShipper;
use Shiplico\Connector\Model\Settings;

class OrderShipperTest extends TestCase
{
    #[DataProvider('carriers')]
    public function testShipsTheOrder(string $carrier, string $code, string $title): void
    {
        $track = $this->ship(true, $carrier);

        self::assertSame([$code, $title, '1Z999AA10123456784'], [
            $track->getCarrierCode(),
            $track->getTitle(),
            $track->getTrackNumber(),
        ]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function carriers(): iterable
    {
        yield 'known by Magento' => ['ups', 'ups', 'UPS'];
        yield 'unknown by Magento' => ['colissimo', 'custom', 'Colissimo'];
        yield 'added later to Shiplico' => ['new_carrier', 'custom', 'new_carrier'];
    }

    public function testDoesNotShipTwice(): void
    {
        $this->ship(false, isWaiting: false);
    }

    public function testDoesNotShipTheOrderOfAnotherShop(): void
    {
        $this->ship(false, reference: 'OTHER');
    }

    public function testIgnoresAnOrderThatWasDeleted(): void
    {
        $this->ship(false, exists: false);
    }

    private function ship(
        bool $isShipped,
        string $carrier = 'ups',
        string $reference = '000000007',
        bool $isWaiting = true,
        bool $exists = true
    ): TrackCreation {
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn('7');
        $order->method('getIncrementId')->willReturn('000000007');
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('get')->willReturnCallback(
            static fn (): Order => $exists ? $order : throw new NoSuchEntityException()
        );
        $describer = $this->createStub(OrderDescriber::class);
        $describer->method('isWaiting')->willReturn($isWaiting);
        $settings = $this->createStub(Settings::class);
        $settings->method('mustNotifyBuyer')->willReturn(true);
        $track = new TrackCreation();
        $tracks = $this->createStub(ShipmentTrackCreationInterfaceFactory::class);
        $tracks->method('create')->willReturn($track);
        $shipOrder = $this->createMock(ShipOrderInterface::class);
        $shipOrder->expects($isShipped ? self::once() : self::never())->method('execute')
            ->with(7, [], true, false, null, [$track]);

        (new OrderShipper($orders, $describer, $shipOrder, $tracks, $settings))->ship([
            'order' => ['id' => '7', 'reference' => $reference],
            'carrier' => $carrier,
            'trackingNumber' => '1Z999AA10123456784',
        ]);

        return $track;
    }
}
