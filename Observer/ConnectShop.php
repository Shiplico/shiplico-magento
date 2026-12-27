<?php

declare(strict_types=1);

namespace Shiplico\Connector\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\Settings;
use Shiplico\Exception\AuthenticationException;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\Exception\NotFoundException;
use Shiplico\Exception\PermissionException;
use Shiplico\ShiplicoClient;

/**
 * Checks the key when the merchant saves it, then asks Shiplico to send the tracking numbers to this shop.
 */
class ConnectShop implements ObserverInterface
{
    private const EVENTS = ['label.created', 'delivery_modes.updated'];

    public function __construct(
        private readonly Settings $settings,
        private readonly ClientFactory $clients,
        private readonly StoreManagerInterface $stores,
        private readonly ManagerInterface $messages
    ) {
    }

    public function execute(Observer $observer): void
    {
        $website = (string) $observer->getEvent()->getData('website');
        $store = (string) $observer->getEvent()->getData('store');
        [$scope, $scopeId, $target] = match (true) {
            $store !== '' => [ScopeInterface::SCOPE_STORES, (int) $store, $this->stores->getStore($store)],
            $website !== '' => [ScopeInterface::SCOPE_WEBSITES, (int) $website, $this->getWebsiteStore($website)],
            default => [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0, $this->stores->getDefaultStoreView()],
        };

        $key = $this->settings->getApiKey($scope, $scopeId);
        if ($key === '') {
            return;
        }

        $baseUrl = $target->getBaseUrl(UrlInterface::URL_TYPE_LINK, true);
        try {
            $this->connect($this->clients->create($key), $baseUrl, $scope, $scopeId);
        } catch (ExceptionInterface $exception) {
            $this->messages->addErrorMessage(
                (string) __('The connection to Shiplico does not work. %1', $this->explain($exception))
            );
        }
    }

    private function getWebsiteStore(string $websiteId): Store
    {
        /** @var Website $website */
        $website = $this->stores->getWebsite($websiteId);

        return $website->getDefaultStore();
    }

    private function connect(ShiplicoClient $shiplico, string $baseUrl, string $scope, int $scopeId): void
    {
        if (!str_starts_with($baseUrl, 'https://')) {
            $shiplico->webhookEndpoints->list();
            // phpcs:ignore Generic.Files.LineLength
            $this->messages->addWarningMessage((string) __('The orders go to Shiplico, but the tracking numbers do not come back: the address of the shop must start with https://.'));

            return;
        }

        // Each key has its own secret, so the address says where the secret is.
        $path = 'shiplico/webhook' . ($scopeId === 0 ? '' : "/index/$scope/$scopeId");
        $endpoint = ['url' => $baseUrl . $path, 'events' => self::EVENTS];
        if (!$this->updateWebhook($shiplico, $this->settings->getWebhookId($scope, $scopeId), $endpoint)) {
            $created = $shiplico->webhookEndpoints->create($endpoint);
            $this->settings->saveWebhook($created->id, (string) $created->secret, $scope, $scopeId);
        }
        $this->messages->addSuccessMessage((string) __('The shop is connected to Shiplico.'));
    }

    /**
     * @param array{url: string, events: list<string>} $endpoint
     */
    private function updateWebhook(ShiplicoClient $shiplico, string $id, array $endpoint): bool
    {
        if ($id === '') {
            return false;
        }

        try {
            $shiplico->webhookEndpoints->update($id, $endpoint);
        } catch (NotFoundException) {
            // The address was deleted in Shiplico, or the key opens another shop.
            return false;
        }

        return true;
    }

    private function explain(ExceptionInterface $exception): Phrase|string
    {
        return match (true) {
            $exception instanceof AuthenticationException => __('The API key is missing, unknown or revoked.'),
            $exception instanceof PermissionException => __('The plan of the shop does not include the API.'),
            default => $exception->getMessage(),
        };
    }
}
