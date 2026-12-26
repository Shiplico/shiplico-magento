<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Shiplico\Connector\Model\ResourceModel\PickupChoice;
use Shiplico\Connector\Model\ResourceModel\Queue;
use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\PickupPoint;
use Shiplico\ShiplicoClient;

/**
 * Finds the points near a buyer and saves the choice.
 */
class PickupPoints
{
    /** What the API accepts, in grams. */
    private const MAX_WEIGHT = 999999;

    public function __construct(
        private readonly OrderDescriber $describer,
        private readonly Settings $settings,
        private readonly ClientFactory $clients,
        private readonly PickupChoice $choices,
        private readonly Queue $queue
    ) {
    }

    /**
     * Tells whether the parcel can still go to another point.
     */
    public function canChange(Order $order): bool
    {
        if (!$order->canShip() || $this->getKey($order) === '') {
            return false;
        }

        // Another module can have its own points.
        return $this->getLabel($order) !== null || !isset($this->describer->describe($order)['pickupPoint']);
    }

    /**
     * Gives the name and the address of the chosen point.
     */
    public function getLabel(Order $order): ?string
    {
        return $this->choices->find((int) $order->getEntityId())['label'] ?? null;
    }

    /**
     * @return list<PickupPoint>
     *
     * @throws ApiConnectionException|ApiErrorException
     */
    public function near(Order $order, string $postalCode): array
    {
        $data = $this->describer->describe($order);
        $recipient = $data['recipient'] ?? [];
        if ($postalCode === '' || !isset($recipient['country']) || ($data['deliveryMode'] ?? '') === '') {
            return [];
        }

        $grams = ($data['weightUnit'] ?? 'kg') === 'kg' ? 1000 : 453.59237;

        return $this->createClient($order)->pickupPoints->list(array_filter([
            'deliveryMode' => $data['deliveryMode'],
            'country' => $recipient['country'],
            'postalCode' => $postalCode,
            // The city belongs to the postal code of the order only.
            'city' => $postalCode === ($recipient['postalCode'] ?? null) ? $recipient['city'] ?? null : null,
            'weight' => isset($data['weight']) ? min(self::MAX_WEIGHT, (int) ceil($data['weight'] * $grams)) : null,
        ], static fn (int|string|null $value): bool => $value !== null));
    }

    /**
     * Saves the point, then sends it to Shiplico if the order is paid.
     *
     * @return bool false when the parcel is already in a batch or has a label
     */
    public function choose(Order $order, PickupPoint $point): bool
    {
        $orderId = (int) $order->getEntityId();
        $previous = $this->choices->find($orderId);
        $this->choices->replace($orderId, [
            'point' => $point->id,
            'network' => $point->network,
            'label' => $point->name . ', ' . $this->formatAddress($point),
        ]);

        // An order without a payment leaves later, with its point.
        if (!$this->describer->isWaiting($order)) {
            return true;
        }

        try {
            $this->createClient($order)->orders->send((string) $orderId, $this->describer->describe($order));
        } catch (ConflictException) {
            // The parcel goes to the previous point.
            $this->choices->replace($orderId, $previous);

            return false;
        } catch (ApiConnectionException | ApiErrorException) {
            $this->queue->add($orderId);
        }

        return true;
    }

    public function formatAddress(PickupPoint $point): string
    {
        return sprintf('%s, %s %s', $point->address, $point->postalCode, $point->city);
    }

    private function createClient(Order $order): ShiplicoClient
    {
        return $this->clients->create($this->getKey($order));
    }

    private function getKey(Order $order): string
    {
        return $this->settings->getApiKey(ScopeInterface::SCOPE_STORE, $order->getStoreId());
    }
}
