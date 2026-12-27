<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model\Carrier;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\Result;
use Magento\Shipping\Model\Rate\ResultFactory;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;
use Shiplico\Connector\Model\DeliveryModes;
use Shiplico\Connector\Model\OrderDescriber;
use Shiplico\Connector\Model\Settings;
use Shiplico\DeliveryMode;
use Shiplico\Exception\ExceptionInterface;

/**
 * Shows the delivery modes of Shiplico at the checkout. Each mode is a method of this carrier.
 */
class Shiplico extends AbstractCarrier implements CarrierInterface
{
    public const CODE = 'shiplico';

    /**
     * @var string
     */
    protected $_code = self::CODE;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $errors,
        LoggerInterface $logger,
        private readonly Settings $settings,
        private readonly DeliveryModes $modes,
        private readonly ResultFactory $results,
        private readonly MethodFactory $methods
    ) {
        parent::__construct($scopeConfig, $errors, $logger);
    }

    /**
     * Gives the modes that have a price for the address and the cart.
     */
    public function collectRates(RateRequest $request): Result|false
    {
        if (!$this->getConfigFlag('active')) {
            return false;
        }

        $storeId = $request->getStoreId();
        $unit = $this->_scopeConfig->getValue(
            DirectoryHelper::XML_PATH_WEIGHT_UNIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        $weight = (float) $request->getPackageWeight() * ($unit === 'kgs' ? 1000 : OrderDescriber::GRAMS_PER_POUND);
        // Magento gives the discount only as the difference between these two values.
        $discount = (float) $request->getPackageValue() - (float) $request->getPackageValueWithDiscount();
        $goods = (float) $request->getData('base_subtotal_incl_tax') - $discount;
        /** @var \Magento\Directory\Model\Currency $currency */
        $currency = $request->getData('base_currency');

        $result = $this->results->create();
        foreach ($this->getModes($storeId) as $mode) {
            $price = $mode->priceFor(
                (string) $request->getDestCountryId(),
                round($weight, 3),
                (int) round($goods * 100),
                (string) $request->getDestPostcode()
            );
            // Magento converts the prices from the currency of the store to the currency of the buyer.
            if ($price === null || $mode->currency !== $currency->getCurrencyCode()) {
                continue;
            }

            $method = $this->methods->create();
            $method->setData([
                'carrier' => self::CODE,
                'carrier_title' => $mode->carrierName,
                'method' => $mode->id,
                'method_title' => $mode->name . ($mode->description ? " ($mode->description)" : ''),
            ]);
            // A cart price rule can give a free shipping.
            $method->setPrice($request->getFreeShipping() ? 0 : $price / 100);
            $result->append($method);
        }

        return $result;
    }

    /**
     * Gives the modes to the cart price rules.
     *
     * @return array<string, string>
     */
    public function getAllowedMethods(): array
    {
        return array_column($this->getModes($this->getData('store')), 'name', 'id');
    }

    /**
     * @return list<DeliveryMode>
     */
    private function getModes(int|string|null $storeId): array
    {
        $apiKey = $this->settings->getApiKey(scopeId: $storeId);
        try {
            return $apiKey === '' ? [] : $this->modes->getAll($apiKey);
        } catch (ExceptionInterface $exception) {
            $this->_logger->error('Shiplico does not give the delivery modes.', ['exception' => $exception]);

            return [];
        }
    }
}
