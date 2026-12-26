<?php

declare(strict_types=1);

namespace Shiplico\Connector\ViewModel;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;

/**
 * Gives the map its order and its texts.
 */
class PickupPoint implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Session $checkout,
        private readonly UrlInterface $urls,
        private readonly ScopeConfigInterface $config
    ) {
    }

    /**
     * Gives the address of the points, or nothing when the page has no order.
     */
    public function getUrl(): ?string
    {
        // The pages of the account give their order in the registry. The page that thanks the buyer does not.
        $order = $this->registry->registry('current_order') ?? $this->checkout->getLastRealOrder();
        if (!$order instanceof Order || !$order->getEntityId() || !$order->getProtectCode() || $order->getIsVirtual()) {
            return null;
        }

        return $this->urls->getUrl('shiplico/pickup/points', [
            'order' => $order->getEntityId(),
            'code' => $order->getProtectCode(),
        ]);
    }

    public function getTexts(): string
    {
        return json_encode([
            'title' => __('Your pickup point'),
            'explanation' => __('Choose where you want to collect your parcel.'),
            'postalCode' => __('Postal code'),
            'search' => __('Search'),
            'map' => __('Map of the pickup points'),
            'points' => __('Pickup points'),
            'empty' => __('No pickup point is open here. Try another postal code.'),
            'save' => __('Use this point'),
            'saved' => __('Your parcel goes to this point'),
            'change' => __('Change the point'),
            'late' => __('Your parcel is already being prepared, so the point cannot change. Contact the shop.'),
            'failure' => __('The pickup points are not available. Try again in a few minutes.'),
        ], JSON_THROW_ON_ERROR);
    }

    public function getTiles(): string
    {
        return (string) $this->config->getValue('shiplico/map/tiles', ScopeInterface::SCOPE_STORE);
    }

    public function getAttribution(): string
    {
        return (string) $this->config->getValue('shiplico/map/attribution', ScopeInterface::SCOPE_STORE);
    }
}
