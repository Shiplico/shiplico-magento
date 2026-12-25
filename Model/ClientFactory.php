<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Http\Discovery\Psr18Client;
use Magento\Framework\Locale\ResolverInterface;
use Psr\Http\Client\ClientInterface;
use Shiplico\ShiplicoClient;

class ClientFactory
{
    /**
     * @param string $baseUrl another address of the API, for your tests
     */
    public function __construct(
        private readonly ResolverInterface $locale,
        private readonly ?ClientInterface $httpClient = null,
        private readonly string $baseUrl = ShiplicoClient::API_URL
    ) {
    }

    public function create(#[\SensitiveParameter] string $apiKey): ShiplicoClient
    {
        // Magento seems to know every class whose name ends with "Factory", so the SDK must not search for one.
        $factory = new HttpFactory();
        $client = $this->httpClient ?? new Client();

        return new ShiplicoClient(
            $apiKey,
            locale: substr($this->locale->getLocale(), 0, 2),
            httpClient: new Psr18Client($client, $factory, $factory, $factory, $factory, $factory, $factory),
            baseUrl: $this->baseUrl
        );
    }
}
