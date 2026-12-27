<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Model\Carrier;

use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\Method;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\ResultFactory;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shiplico\Connector\Model\Carrier\Shiplico;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\DeliveryModes;
use Shiplico\Connector\Model\Settings;
use Shiplico\Connector\Test\Unit\FakeCache;
use Shiplico\Connector\Test\Unit\FakeShiplico;

class ShiplicoTest extends TestCase
{
    private FakeShiplico $shiplico;

    private FakeCache $cache;

    protected function setUp(): void
    {
        $this->shiplico = new FakeShiplico();
        $this->cache = new FakeCache();
    }

    public function testShowsTheModesOfTheCart(): void
    {
        self::assertSame([[
            'carrier' => 'shiplico',
            'carrier_title' => 'UPS',
            'method' => FakeShiplico::MODE,
            'method_title' => 'Tracked delivery (2 working days)',
            'price' => 9.9,
        ]], $this->collect());
    }

    /**
     * @param array<string, mixed> $request
     */
    #[DataProvider('carts')]
    public function testCalculatesThePrice(?float $price, array $request, string $unit = 'lbs'): void
    {
        self::assertEquals($price === null ? [] : [$price], array_column($this->collect($request, $unit), 'price'));
    }

    /**
     * @return iterable<string, array{float|null, array<string, mixed>, 2?: string}>
     */
    public static function carts(): iterable
    {
        yield 'pounds' => [9.9, ['package_weight' => 2.2]];
        yield 'kilograms' => [14.9, ['package_weight' => 2.2], 'kgs'];
        yield 'too heavy' => [null, ['package_weight' => 12]];
        yield 'another country' => [null, ['dest_country_id' => 'JP']];
        yield 'free amount' => [0.0, ['base_subtotal_incl_tax' => 100]];
        yield 'below the free amount after the discount' => [
            9.9,
            ['base_subtotal_incl_tax' => 100, 'package_value_with_discount' => 40],
        ];
        yield 'free by a rule' => [0.0, ['free_shipping' => true]];
    }

    public function testHidesTheModesOfAnotherCurrency(): void
    {
        self::assertSame([], $this->collect(currency: 'EUR'));
    }

    public function testKeepsTheModesWhenShiplicoDoesNotAnswer(): void
    {
        $this->collect();
        $this->collect();
        self::assertCount(1, $this->shiplico->calls);

        $this->cache->items = preg_replace('/"expiresAt":\d+/', '"expiresAt":1', $this->cache->items);
        $this->shiplico->statuses = [401];
        self::assertCount(1, $this->collect());
        self::assertCount(2, $this->shiplico->calls);
    }

    public function testShowsNothingWithoutACopy(): void
    {
        $this->shiplico->statuses = [401];

        self::assertSame([], $this->collect());
    }

    public function testTheMerchantCanHideTheModes(): void
    {
        self::assertFalse($this->carrier(isActive: false)->collectRates(new RateRequest()));
    }

    public function testGivesTheModesToTheCartPriceRules(): void
    {
        self::assertSame([FakeShiplico::MODE => 'Tracked delivery'], $this->carrier()->getAllowedMethods());
    }

    /**
     * @param array<string, mixed> $request
     *
     * @return list<array<string, mixed>>
     */
    private function collect(array $request = [], string $unit = 'lbs', string $currency = 'USD'): array
    {
        $base = $this->createStub(Currency::class);
        $base->method('getCurrencyCode')->willReturn($currency);
        $result = $this->carrier($unit)->collectRates(new RateRequest($request + [
            'store_id' => 1,
            'dest_country_id' => 'US',
            'dest_postcode' => '78701',
            'package_weight' => 1.5,
            'package_value' => 50,
            'package_value_with_discount' => 50,
            'base_subtotal_incl_tax' => 60,
            'base_currency' => $base,
        ]));
        self::assertInstanceOf(Result::class, $result);

        return array_map(static fn (Method $method): array => $method->getData(), $result->getAllRates());
    }

    private function carrier(string $unit = 'lbs', bool $isActive = true): Shiplico
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($unit);
        $config->method('isSetFlag')->willReturn($isActive);
        $settings = $this->createStub(Settings::class);
        $settings->method('getApiKey')->willReturn('test-key');
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $prices = $this->createStub(PriceCurrencyInterface::class);
        $prices->method('round')->willReturnArgument(0);
        $results = $this->createStub(ResultFactory::class);
        $results->method('create')->willReturn(new Result($this->createStub(StoreManagerInterface::class)));
        $methods = $this->createStub(MethodFactory::class);
        $methods->method('create')->willReturnCallback(static fn (): Method => new Method($prices));

        return new Shiplico(
            $config,
            $this->createStub(ErrorFactory::class),
            new NullLogger(),
            $settings,
            new DeliveryModes(new ClientFactory($locale, $this->shiplico), $this->cache),
            $results,
            $methods
        );
    }
}
