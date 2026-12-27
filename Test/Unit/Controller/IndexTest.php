<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit\Controller;

use Laminas\Http\Headers;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shiplico\Connector\Controller\Webhook\Index;
use Shiplico\Connector\Model\DeliveryModes;
use Shiplico\Connector\Model\OrderShipper;
use Shiplico\Connector\Model\Settings;
use Shiplico\Connector\Test\Unit\FakeShiplico;

class IndexTest extends TestCase
{
    public function testShipsTheOrderOfANewLabel(): void
    {
        $this->receive(204, true);
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('otherMessages')]
    public function testIgnoresTheOtherMessages(string $type, array $changes): void
    {
        $this->receive(204, false, $type, $changes);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function otherMessages(): iterable
    {
        yield 'specimen' => ['label.created', ['simulated' => true]];
        yield 'return' => ['return.created', ['isReturn' => true]];
        yield 'test' => ['ping', []];
    }

    public function testReadsTheDeliveryModesAgain(): void
    {
        $this->receive(204, false, 'delivery_modes.updated');
    }

    public function testReadsTheSecretOfTheStore(): void
    {
        $this->receive(204, true, scope: ['stores' => '3']);
    }

    public function testRefusesAnUnknownStore(): void
    {
        $this->receive(401, false, scope: ['stores' => '99']);
    }

    public function testRefusesAWrongSignature(): void
    {
        $this->receive(401, false, secret: 'whsec_d3Jvbmc=');
    }

    public function testRefusesEveryMessageBeforeTheConnection(): void
    {
        $this->receive(401, false, savedSecret: '');
    }

    /**
     * @param array<string, mixed>  $changes
     * @param array<string, string> $scope   the parameters of the address
     */
    private function receive(
        int $status,
        bool $isShipped,
        string $type = 'label.created',
        array $changes = [],
        string $secret = FakeShiplico::SECRET,
        string $savedSecret = FakeShiplico::SECRET,
        array $scope = []
    ): void {
        $body = json_encode(['type' => $type, 'timestamp' => date(DATE_ATOM), 'data' => $changes + [
            'order' => ['id' => '7', 'reference' => '000000007'],
            'carrier' => 'ups',
            'carrierName' => 'UPS',
            'trackingNumber' => '1Z999AA10123456784',
            'isReturn' => false,
            'simulated' => false,
        ]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $key = (string) base64_decode(substr($secret, 6), true);
        $signature = base64_encode(hash_hmac('sha256', "msg_1.$timestamp.$body", $key, true));

        $request = $this->createStub(HttpRequest::class);
        $request->method('getContent')->willReturn($body);
        $request->method('getParam')->willReturnCallback(static fn (string $name): ?string => $scope[$name] ?? null);
        $request->method('getHeaders')->willReturn((new Headers())->addHeaders([
            'Webhook-Id' => 'msg_1',
            'Webhook-Timestamp' => (string) $timestamp,
            'Webhook-Signature' => "v1,$signature",
        ]));
        $result = $this->createMock(Raw::class);
        $result->expects(self::once())->method('setHttpResponseCode')->with($status)->willReturnSelf();
        $results = $this->createStub(RawFactory::class);
        $results->method('create')->willReturn($result);
        $settings = $this->createStub(Settings::class);
        $settings->method('getWebhookSecret')->willReturnCallback(
            static fn (string $type, ?int $id): string => match ([$type, $id]) {
                ['default', null], ['stores', 3] => $savedSecret,
                default => throw new NoSuchEntityException(),
            }
        );
        $shipper = $this->createMock(OrderShipper::class);
        $shipper->expects($isShipped ? self::once() : self::never())->method('ship');

        $modes = $this->createMock(DeliveryModes::class);
        $modes->expects($type === 'delivery_modes.updated' ? self::once() : self::never())->method('refresh');

        (new Index($request, $results, $settings, $shipper, $modes))->execute();
    }
}
