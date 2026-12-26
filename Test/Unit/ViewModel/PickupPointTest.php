<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\ViewModel;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\ViewModel\PickupPoint;

class PickupPointTest extends TestCase
{
    public function testFindsTheOrderOfThePage(): void
    {
        self::assertSame('shiplico/pickup/points/7/code7', $this->create('7')->getUrl());
        self::assertSame('shiplico/pickup/points/8/code7', $this->create('7', '8')->getUrl());
    }

    public function testShowsNothingWithoutAnOrder(): void
    {
        self::assertNull($this->create(null)->getUrl());
    }

    public function testGivesTheTexts(): void
    {
        self::assertStringContainsString('"title":"Your pickup point"', $this->create('7')->getTexts());
    }

    private function create(?string $last, ?string $current = null): PickupPoint
    {
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturn($current === null ? null : $this->createOrder($current));
        $checkout = $this->createStub(Session::class);
        $checkout->method('getLastRealOrder')->willReturn($this->createOrder($last));
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route, array $parameters): string => $route . '/' . implode('/', $parameters)
        );

        return new PickupPoint($registry, $checkout, $urls, $this->createStub(ScopeConfigInterface::class));
    }

    private function createOrder(?string $id): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getEntityId')->willReturn($id);
        $order->method('getProtectCode')->willReturn('code7');

        return $order;
    }
}
