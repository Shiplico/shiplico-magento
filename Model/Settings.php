<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Reads and writes the settings. Each store can have its own key.
 */
class Settings
{
    private const API_KEY = 'shiplico/connection/api_key';
    private const NOTIFY_BUYER = 'shiplico/connection/notify_buyer';
    private const WEBHOOK_ID = 'shiplico/webhook/id';
    private const WEBHOOK_SECRET = 'shiplico/webhook/secret';

    public function __construct(
        private readonly ReinitableConfigInterface $config,
        private readonly WriterInterface $writer,
        private readonly TypeListInterface $caches,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function getApiKey(string $scope = ScopeInterface::SCOPE_STORE, int|string|null $scopeId = null): string
    {
        return trim($this->encryptor->decrypt((string) $this->config->getValue(self::API_KEY, $scope, $scopeId)));
    }

    public function mustNotifyBuyer(int|string|null $storeId): bool
    {
        return $this->config->isSetFlag(self::NOTIFY_BUYER, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getWebhookId(string $scope, int|string|null $scopeId): string
    {
        return (string) $this->config->getValue(self::WEBHOOK_ID, $scope, $scopeId);
    }

    public function getWebhookSecret(string $scope, int|string|null $scopeId): string
    {
        return $this->encryptor->decrypt((string) $this->config->getValue(self::WEBHOOK_SECRET, $scope, $scopeId));
    }

    /**
     * @param string $scope "default", "websites" or "stores"
     */
    public function saveWebhook(string $id, #[\SensitiveParameter] string $secret, string $scope, int $scopeId): void
    {
        $this->writer->save(self::WEBHOOK_ID, $id, $scope, $scopeId);
        $this->writer->save(self::WEBHOOK_SECRET, $this->encryptor->encrypt($secret), $scope, $scopeId);
        $this->caches->cleanType(ConfigCache::TYPE_IDENTIFIER);
        $this->config->reinit();
    }
}
