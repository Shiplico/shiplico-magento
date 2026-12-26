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
    /** The carriers of Shiplico and their code in Magento, which gives a link to the tracking page. */
    private const CARRIERS = [
        'chronopost' => ['custom', 'Chronopost'],
        'colissimo' => ['custom', 'Colissimo'],
        'dhl_express' => ['dhl', 'DHL Express'],
        'dpd' => ['custom', 'DPD'],
        'fedex' => ['fedex', 'FedEx'],
        'gls' => ['custom', 'GLS'],
        'mondial_relay' => ['custom', 'Mondial Relay'],
        'ups' => ['ups', 'UPS'],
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

        [$code, $title] = self::CARRIERS[$parcel['carrier']] ?? ['custom', (string) $parcel['carrier']];
        $track = $this->tracks->create();
        $track->setCarrierCode($code);
        $track->setTitle($title);
        $track->setTrackNumber($parcel['trackingNumber']);

        $this->shipOrder->execute(
            (int) $order->getEntityId(),
            notify: $this->settings->mustNotifyBuyer($order->getStoreId()),
            tracks: [$track]
        );
    }
}
