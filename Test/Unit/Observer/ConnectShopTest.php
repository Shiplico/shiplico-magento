<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\Settings;
use Shiplico\Connector\Observer\ConnectShop;
use Shiplico\Connector\Test\Unit\FakeShiplico;

class ConnectShopTest extends TestCase
{
    private FakeShiplico $shiplico;

    private Settings&MockObject $settings;

    private ManagerInterface&MockObject $messages;

    protected function setUp(): void
    {
        $this->shiplico = new FakeShiplico();
        $this->settings = $this->createMock(Settings::class);
        $this->messages = $this->createMock(ManagerInterface::class);
    }

    public function testConnectsTheShop(): void
    {
        $this->settings->expects(self::once())->method('saveWebhook')
            ->with('0199f0c5-7d3e-7b1a-9c1d-2f4e6a8b0c1d', FakeShiplico::SECRET, 'default', 0);
        $this->messages->expects(self::once())->method('addSuccessMessage');
        $this->save();

        self::assertSame([[
            'method' => 'POST',
            'path' => '/webhook-endpoints',
            'body' => [
                'url' => 'https://shop.example.com/shiplico/webhook',
                'events' => ['label.created', 'delivery_modes.updated'],
            ],
        ]], $this->shiplico->calls);
    }

    public function testSavesTheAddressOfAWebsiteWithItsKey(): void
    {
        $this->settings->expects(self::once())->method('saveWebhook')
            ->with(self::anything(), self::anything(), 'websites', 2);
        $this->save(['website' => '2']);

        self::assertStringEndsWith('/shiplico/webhook/index/websites/2', $this->shiplico->calls[0]['body']['url']);
    }

    public function testSavesTheAddressOfAStoreWithItsKey(): void
    {
        $this->settings->expects(self::once())->method('saveWebhook')
            ->with(self::anything(), self::anything(), 'stores', 3);
        $this->save(['website' => '2', 'store' => '3']);

        self::assertStringEndsWith('/shiplico/webhook/index/stores/3', $this->shiplico->calls[0]['body']['url']);
    }

    public function testKeepsTheAddressThatExists(): void
    {
        $this->settings->method('getWebhookId')->willReturn('known');
        $this->settings->expects(self::never())->method('saveWebhook');
        $this->save();

        self::assertSame(['PUT'], array_column($this->shiplico->calls, 'method'));
    }

    public function testCreatesTheAddressAgainWhenItWasDeleted(): void
    {
        $this->settings->method('getWebhookId')->willReturn('deleted');
        $this->settings->expects(self::once())->method('saveWebhook');
        $this->shiplico->statuses = [404, 201];
        $this->save();

        self::assertSame(['PUT', 'POST'], array_column($this->shiplico->calls, 'method'));
    }

    public function testOnlyChecksTheKeyWithoutEncryption(): void
    {
        $this->messages->expects(self::once())->method('addWarningMessage');
        $this->save(shopUrl: 'http://localhost/');

        self::assertSame(['GET'], array_column($this->shiplico->calls, 'method'));
    }

    public function testExplainsAWrongKey(): void
    {
        $this->shiplico->statuses = [401];
        $this->messages->expects(self::once())->method('addErrorMessage')->with(
            'The connection to Shiplico does not work. The API key is missing, unknown or revoked.'
        );
        $this->save();
    }

    public function testDoesNothingWithoutAKey(): void
    {
        $this->save(key: '');

        self::assertSame([], $this->shiplico->calls);
    }

    /**
     * @param array<string, string> $scope
     */
    private function save(
        array $scope = [],
        string $key = 'test-key',
        string $shopUrl = 'https://shop.example.com/'
    ): void {
        $this->settings->method('getApiKey')->willReturn($key);
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturn($shopUrl);
        $website = $this->createStub(Website::class);
        $website->method('getDefaultStore')->willReturn($store);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $stores->method('getWebsite')->willReturn($website);
        $stores->method('getDefaultStoreView')->willReturn($store);

        (new ConnectShop($this->settings, new ClientFactory($locale, $this->shiplico), $stores, $this->messages))
            ->execute(new Observer(['event' => new Event($scope)]));
    }
}
