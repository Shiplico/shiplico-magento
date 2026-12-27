<?php

declare(strict_types=1);

namespace Shiplico\Connector\Controller\Webhook;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\ScopeInterface;
use Shiplico\Connector\Model\DeliveryModes;
use Shiplico\Connector\Model\OrderShipper;
use Shiplico\Connector\Model\Settings;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\Exception\SignatureVerificationException;
use Shiplico\Webhook;
use Shiplico\WebhookEvent;

/**
 * Receives the messages of Shiplico at /shiplico/webhook.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly RawFactory $results,
        private readonly Settings $settings,
        private readonly OrderShipper $shipper,
        private readonly DeliveryModes $modes
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->results->create();

        [$scope, $scopeId] = $this->getScope();
        try {
            $event = Webhook::constructEvent(
                (string) $this->request->getContent(),
                $this->request->getHeaders()->toArray(),
                $this->settings->getWebhookSecret($scope, $scopeId)
            );
        } catch (SignatureVerificationException | NoSuchEntityException) {
            return $result->setHttpResponseCode(401);
        }

        if ($event->type === WebhookEvent::DELIVERY_MODES_UPDATED) {
            try {
                $this->modes->refresh($this->settings->getApiKey($scope, $scopeId));
            } catch (ExceptionInterface) {
                // Shiplico sends the message again later.
                return $result->setHttpResponseCode(503);
            }

            return $result->setHttpResponseCode(204);
        }

        $parcel = $event->data;
        // The number of a specimen does not exist at the carrier.
        if ($event->type === 'label.created'
            && !$parcel['simulated']
            && !$parcel['isReturn']
            && $parcel['trackingNumber'] !== null
        ) {
            $this->shipper->ship($parcel);
        }

        return $result->setHttpResponseCode(204);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * The signature proves that the message comes from Shiplico.
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    /**
     * Each key has its own address, which names the website or the store view.
     *
     * @return array{string, int|null}
     */
    private function getScope(): array
    {
        foreach ([ScopeInterface::SCOPE_STORES, ScopeInterface::SCOPE_WEBSITES] as $scope) {
            $scopeId = $this->request->getParam($scope);
            if ($scopeId !== null) {
                return [$scope, (int) $scopeId];
            }
        }

        return [ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null];
    }
}
