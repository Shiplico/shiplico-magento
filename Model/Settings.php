<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads the settings. Each store can have its own key.
 */
class Settings
{
    private const API_KEY = 'shiplico/connection/api_key';

    public function __construct(
        private readonly ReinitableConfigInterface $config,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function getApiKey(string $scope = ScopeInterface::SCOPE_STORE, int|string|null $scopeId = null): string
    {
        return trim($this->encryptor->decrypt((string) $this->config->getValue(self::API_KEY, $scope, $scopeId)));
    }
}
