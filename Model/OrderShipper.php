<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\ShipmentTrackCreationInterfaceFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\ShipOrderInterface;
use Magento\Sales\Model\Order;

/**
 * Creates the shipment of an order with its tracking number.
 */
class OrderShipper
{
    /** The carriers that Magento knows: their code gives a link to the tracking page. */
    private const CODES = [
        'dhl_express' => 'dhl',
        'fedex' => 'fedex',
        'ups' => 'ups',
    ];

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderDescriber $describer,
        private readonly ShipOrderInterface $shipOrder,
        private readonly ShipmentTrackCreationInterfaceFactory $tracks,
        private readonly Settings $settings
    ) {
    }

    /**
     * @param array<string, mixed> $parcel the parcel given by Shiplico
     */
    public function ship(array $parcel): void
    {
        try {
            /** @var Order $order */
            $order = $this->orders->get((int) $parcel['order']['id']);
        } catch (NoSuchEntityException) {
            return;
        }

        // The identifier alone does not prove that Shiplico speaks about this shop.
        // A second message finds nothing to ship.
        if ($order->getIncrementId() !== $parcel['order']['reference'] || !$this->describer->isWaiting($order)) {
            return;
        }

        $track = $this->tracks->create();
        $track->setCarrierCode(self::CODES[$parcel['carrier']] ?? 'custom');
        $track->setTitle($parcel['carrierName']);
        $track->setTrackNumber($parcel['trackingNumber']);

        $this->shipOrder->execute(
            (int) $order->getEntityId(),
            notify: $this->settings->mustNotifyBuyer($order->getStoreId()),
            tracks: [$track]
        );
    }
}
