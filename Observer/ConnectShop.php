<?php

declare(strict_types=1);

namespace Shiplico\Connector\Observer;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Magento\Store\Model\ScopeInterface;
use Shiplico\Connector\Model\ClientFactory;
use Shiplico\Connector\Model\Settings;
use Shiplico\Exception\AuthenticationException;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\Exception\PermissionException;
use Shiplico\ShiplicoClient;

/**
 * Checks the key when the merchant saves it.
 */
class ConnectShop implements ObserverInterface
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ClientFactory $clients,
        private readonly ManagerInterface $messages
    ) {
    }

    public function execute(Observer $observer): void
    {
        $website = (string) $observer->getEvent()->getData('website');
        $store = (string) $observer->getEvent()->getData('store');
        [$scope, $scopeId] = match (true) {
            $store !== '' => [ScopeInterface::SCOPE_STORES, (int) $store],
            $website !== '' => [ScopeInterface::SCOPE_WEBSITES, (int) $website],
            default => [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0],
        };

        $key = $this->settings->getApiKey($scope, $scopeId);
        if ($key === '') {
            return;
        }

        try {
            $this->connect($this->clients->create($key));
        } catch (ExceptionInterface $exception) {
            $this->messages->addErrorMessage(
                (string) __('The connection to Shiplico does not work. %1', $this->explain($exception))
            );
        }
    }

    private function connect(ShiplicoClient $shiplico): void
    {
        $shiplico->webhookEndpoints->list();
        $this->messages->addSuccessMessage((string) __('The shop is connected to Shiplico.'));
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
