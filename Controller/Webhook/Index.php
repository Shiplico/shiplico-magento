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
use Shiplico\Connector\Model\OrderShipper;
use Shiplico\Connector\Model\Settings;
use Shiplico\Exception\SignatureVerificationException;
use Shiplico\Webhook;

/**
 * Receives the messages of Shiplico at /shiplico/webhook.
 */
class Index implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly RawFactory $results,
        private readonly Settings $settings,
        private readonly OrderShipper $shipper
    ) {
    }

    public function execute(): Raw
    {
        $result = $this->results->create();

        try {
            $event = Webhook::constructEvent(
                (string) $this->request->getContent(),
                $this->request->getHeaders()->toArray(),
                $this->getSecret()
            );
        } catch (SignatureVerificationException | NoSuchEntityException) {
            return $result->setHttpResponseCode(401);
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
     * @throws NoSuchEntityException
     */
    private function getSecret(): string
    {
        foreach ([ScopeInterface::SCOPE_STORES, ScopeInterface::SCOPE_WEBSITES] as $scope) {
            $scopeId = $this->request->getParam($scope);
            if ($scopeId !== null) {
                return $this->settings->getWebhookSecret($scope, (int) $scopeId);
            }
        }

        return $this->settings->getWebhookSecret(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null);
    }
}
