<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Shiplico\Connector\Model\Carrier\Shiplico;
use Shiplico\Connector\Model\ResourceModel\PickupChoice;
use Shiplico\Exception\ExceptionInterface;

/**
 * Describes an order of Magento in the format of the API of Shiplico.
 */
class OrderDescriber
{
    public const GRAMS_PER_POUND = 453.59237;

    public function __construct(
        private readonly ScopeConfigInterface $config,
        private readonly ManagerInterface $events,
        private readonly PickupChoice $choices,
        private readonly Settings $settings,
        private readonly DeliveryModes $modes
    ) {
    }

    /**
     * Tells whether the order is paid and waits for its parcel.
     */
    public function isWaiting(Order $order): bool
    {
        return $order->getState() === Order::STATE_PROCESSING && $order->canShip();
    }

    /**
     * @return array{reference: string, ...}
     */
    public function describe(Order $order): array
    {
        $weight = $this->weigh($order);
        $choice = $this->choices->find((int) $order->getEntityId());
        $unit = $this->config->getValue(
            DirectoryHelper::XML_PATH_WEIGHT_UNIT,
            ScopeInterface::SCOPE_STORE,
            $order->getStoreId()
        );

        $data = new DataObject(array_filter([
            'reference' => (string) $order->getIncrementId(),
            'deliveryMode' => mb_substr($this->nameDelivery($order), 0, 120),
            'weight' => $weight,
            'weightUnit' => $weight === null ? null : ($unit === 'kgs' ? 'kg' : 'lb'),
            'placedAt' => str_replace(' ', 'T', (string) $order->getCreatedAt()) . '+00:00',
            'recipient' => $this->describeRecipient($order),
            'articles' => $this->describeArticles($order, $unit === 'kgs' ? 1000 : self::GRAMS_PER_POUND),
            'currency' => $order->getOrderCurrencyCode(),
            'shippingPrice' => $this->cents(
                (float) $order->getShippingAmount() - (float) $order->getShippingDiscountAmount()
            ),
            'pickupPoint' => $choice['point'] ?? null,
            'pickupNetwork' => $choice['network'] ?? null,
        ], static fn (mixed $value): bool => $value !== null));
        // Another module can change the order here, for example to add its own pickup point.
        $this->events->dispatch('shiplico_order_described', ['order' => $order, 'data' => $data]);

        return $data->getData();
    }

    /**
     * Shiplico knows its own modes by their name. For the other methods, the text of Magento is enough.
     */
    private function nameDelivery(Order $order): string
    {
        $description = (string) $order->getShippingDescription();
        [$carrier, $method] = explode('_', (string) $order->getData('shipping_method'), 2) + ['', ''];
        if ($carrier !== Shiplico::CODE) {
            return $description;
        }

        try {
            $modes = $this->modes->getAll($this->settings->getApiKey(scopeId: $order->getStoreId()));
        } catch (ExceptionInterface) {
            return $description;
        }

        return array_column($modes, 'name', 'id')[$method] ?? $description;
    }

    /**
     * Describes the articles for the customs declaration, with their price after the discounts and without the taxes.
     *
     * @return list<array<string, int|string>>
     */
    private function describeArticles(Order $order, float $grams): array
    {
        $articles = [];
        foreach ($order->getAllItems() as $item) {
            $ordered = (float) $item->getQtyOrdered();
            $quantity = (int) ceil($ordered - (float) $item->getQtyRefunded() - (float) $item->getQtyCanceled());
            if ($item->getIsVirtual() || $item->isDummy(true) || $quantity <= 0) {
                continue;
            }
            // The compensation is the tax that the discount already contains.
            $total = (float) $item->getRowTotal()
                - (float) $item->getDiscountAmount()
                + (float) $item->getDiscountTaxCompensationAmount();
            $origin = (string) $item->getProduct()?->getData('country_of_manufacture');
            $weight = (float) $item->getWeight();
            $articles[] = array_filter([
                'name' => mb_substr((string) $item->getName(), 0, 255) ?: '?',
                'quantity' => $quantity,
                'unitPrice' => $this->cents($total / $ordered),
                'reference' => mb_substr((string) $item->getSku(), 0, 190) ?: null,
                'weight' => $weight > 0 ? max(1, (int) round($weight * $grams)) : null,
                'origin' => $origin ?: null,
            ], static fn (int|string|null $value): bool => $value !== null);
        }

        return $articles;
    }

    private function cents(float $amount): int
    {
        return max(0, (int) round($amount * 100));
    }

    /**
     * Adds the weights of the products. One unknown weight makes the total unknown, never too low.
     */
    private function weigh(Order $order): ?string
    {
        $total = 0.0;
        foreach ($order->getAllItems() as $item) {
            // A dummy item only groups or details another item, such as the choice of a configurable product.
            if ($item->getIsVirtual() || $item->isDummy(true)) {
                continue;
            }
            $weight = (float) $item->getWeight();
            if ($weight <= 0) {
                return null;
            }
            $total += $weight * (float) $item->getQtyOrdered();
        }

        return $total > 0 ? rtrim(rtrim(number_format($total, 6, '.', ''), '0'), '.') : null;
    }

    /**
     * @return array<string, string>
     */
    private function describeRecipient(Order $order): array
    {
        $address = $order->getShippingAddress();
        if (!$address) {
            return [];
        }

        $street = $address->getStreet();
        $country = $address->getCountryId();

        return array_filter([
            'name' => trim($address->getFirstname() . ' ' . $address->getLastname()),
            'company' => $address->getCompany(),
            'line1' => array_shift($street),
            'line2' => implode(' ', array_filter($street)),
            'postalCode' => $address->getPostcode(),
            'city' => $address->getCity(),
            'state' => in_array($country, ['US', 'CA'], true) ? $address->getRegionCode() : null,
            'country' => $country,
            'phone' => $address->getTelephone(),
            'email' => $order->getCustomerEmail(),
        ], static fn (?string $value): bool => $value !== null && trim($value) !== '');
    }
}
