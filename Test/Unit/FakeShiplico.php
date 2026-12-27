<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Answers in place of Shiplico and remembers the calls.
 */
class FakeShiplico implements ClientInterface
{
    public const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    public const MODE = '01a2b37d-e983-759f-9665-cf30719afbec';

    /** @var list<array{method: string, path: string, body: mixed}> */
    public array $calls = [];

    /** @var list<string> */
    public array $queries = [];

    /** @var list<int> */
    public array $statuses = [];

    /** @var list<array<string, mixed>> */
    public array $problems = [];

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $this->calls[] = [
            'method' => $request->getMethod(),
            'path' => $path,
            'body' => json_decode((string) $request->getBody(), true),
        ];
        $this->queries[] = $request->getUri()->getQuery();

        $body = match (true) {
            str_starts_with($path, '/orders') => [
                'id' => '7',
                'reference' => '000000007',
                'status' => 'ready',
                'problems' => $this->problems,
                'parcels' => [],
                'placedAt' => '2026-12-25T10:00:00+00:00',
                'importedAt' => '2026-12-25T10:00:00+00:00',
            ],
            str_starts_with($path, '/pickup-points') => ['totalItems' => 1, 'member' => [[
                'id' => '066974',
                'network' => 'mondial_relay',
                'name' => 'Corner Shop',
                'address' => '8 Test Street',
                'postalCode' => '78701',
                'city' => 'Austin',
                'latitude' => 30.27,
                'longitude' => -97.74,
            ]]],
            $path === '/delivery-modes' => ['totalItems' => 1, 'member' => [[
                'id' => self::MODE,
                'name' => 'Tracked delivery',
                'description' => '2 working days',
                'carrier' => 'ups',
                'carrierName' => 'UPS',
                'service' => 'ups_standard',
                'currency' => 'USD',
                'freeFrom' => 9500,
                'prices' => [
                    ['country' => 'US', 'maxWeight' => 1000, 'amount' => 990],
                    ['country' => 'US', 'maxWeight' => 5000, 'amount' => 1490],
                ],
            ]]],
            $request->getMethod() === 'GET' => ['member' => [], 'totalItems' => 0],
            default => [
                'id' => '0199f0c5-7d3e-7b1a-9c1d-2f4e6a8b0c1d',
                'url' => 'https://shop.example.com',
                'events' => ['label.created'],
                'paused' => false,
                'secret' => self::SECRET,
            ],
        };

        return new Response(
            array_shift($this->statuses) ?? 200,
            ['Content-Type' => 'application/ld+json'],
            json_encode($body, JSON_THROW_ON_ERROR)
        );
    }
}
