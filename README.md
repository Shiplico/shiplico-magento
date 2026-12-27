# Shiplico for Magento 2

[![CI](https://github.com/Shiplico/shiplico-magento/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-magento/actions/workflows/ci.yml)

This module connects Magento Open Source and Adobe Commerce to [Shiplico](https://github.com/Shiplico). It covers the two parts of a delivery:

- **At the checkout**: your buyers see the carriers of the shop, with the price for their address and the weight of their cart.
- **After the payment**: Shiplico gets the order, checks the address and makes the label. The tracking number arrives in the order. The buyer can choose a pickup point on a map.

## Requirements

- Magento 2.4.7 or later
- PHP 8.2 or later
- The [cron](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/cli/configure-cron-jobs) of Magento
- A shop in `https://`, to receive the tracking numbers
- A Shiplico plan that includes the API: Pro, Business or Scale

## Installation

```bash
composer require shiplico/shiplico-magento
bin/magento module:enable Shiplico_Connector
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile`.

## Configuration

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the module.
2. Open **API keys** and create a key.
3. In Magento, open **Stores > Configuration > Sales > Shiplico**, paste the key, then save.

The module checks the key. It then asks Shiplico to send the tracking numbers and the changes of the delivery modes to the shop. If a website or a store view has its own shop in Shiplico, choose it at the top of the page and give its key.

## Carriers at the checkout

You write the delivery modes once, in Shiplico: a name, a carrier, a delay, and a price for each country and weight. Open **Delivery modes** in Shiplico to create them. They appear at the checkout of Magento after you save the key. Then turn off the methods that you do not need, such as **Flat Rate**, under **Stores > Configuration > Sales > Delivery Methods**.

The price follows the country and the postal code of the buyer, the weight of the cart and the price of the products after the discounts. The checkout hides a mode that has no price for the country, that does not accept the weight, or that has another currency than the base currency of the store. A product without a weight counts as zero, so give a weight to every product. A cart price rule with a free shipping also works.

The prices of Shiplico include the taxes. If your shop has a tax class for the shipping, choose **Including Tax** for **Shipping Prices** under **Stores > Configuration > Sales > Tax**.

The module keeps a copy of the modes for one day. When you change a mode in Shiplico, the shop reads the modes again after a few seconds. If Shiplico does not answer, the checkout uses the copy.

To keep only the second part of the module, set **Show the delivery modes of Shiplico** to **No**.

## After the payment

1. The invoice of an order gives it the state **Processing**. The module puts the order in its queue, so the checkout never waits for Shiplico.
2. The cron sends the order in the next minute. If Shiplico does not answer, the module tries again five times in about eight hours.
3. If Shiplico needs a correction, such as a phone number, the module writes it in a comment of the order. You correct the address in the order, and the module sends the order again.
4. You create the label in Shiplico. The module creates the shipment with the tracking number. Magento sends the shipment email to the buyer, unless you turned this email off in the configuration.

A virtual product is not sent. If a product has no weight, the order goes without a weight: the module never invents a weight. The number of a specimen label never arrives in the shop. If an order leaves in several parcels, only the first number goes to Magento.

For a parcel that needs a customs declaration, the module also sends the products and their prices without the taxes. It reads the **Country of Manufacture** of the product. You type the customs code once for each product in Shiplico.

## Pickup points

The buyer chooses the point after the order, in a list and on a map. The block appears in the page that thanks the buyer and in the page of the order. To use it:

1. In Shiplico, select a carrier with pickup points under **Carriers**: Mondial Relay, Chronopost or GLS.
2. In Magento, create a shipping method, for example "Pickup point".
3. In Shiplico, create a delivery rule that links the name of this method to the service with pickup points.

The block appears only for the orders whose rule goes to a pickup point. The buyer can search with another postal code, and can change the point until you create the label or put the order in a batch.

The map comes from [OpenStreetMap](https://www.openstreetmap.org/copyright) and needs no key. OpenStreetMap receives the IP address of the buyer, so name it in the privacy policy of the shop. OpenStreetMap can block a shop with a lot of visits: such a shop types the address of another provider under **Stores > Configuration > Sales > Shiplico**, and adds its domain to the [content security policy](https://developer.adobe.com/commerce/php/development/security/content-security-policies/) for `img-src`. The map uses [Leaflet](https://leafletjs.com), under the BSD 2-Clause license.

The block uses the RequireJS files of the Luma theme. A theme without RequireJS, such as Hyvä, needs its own template for `shiplico.pickup.point`.

If another module of your shop already saves a pickup point, the block does not appear. Give the point to Shiplico with an observer of the event `shiplico_order_described`:

```php
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class AddPickupPoint implements ObserverInterface
{
    public function execute(Observer $observer): void
    {
        $order = $observer->getData('order');
        $observer->getData('data')->addData([
            'pickupPoint' => $order->getData('pickup_point'),
            'pickupNetwork' => 'mondial_relay',
        ]);
    }
}
```

`pickupPoint` is the complete number, with its letters and leading zeros. `pickupNetwork` is `colissimo`, `mondial_relay`, `gls`, `dpd` or `chronopost`. The observer can change every field of the order. The page "API" of the Shiplico documentation lists the fields.

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/phpcs
```

Composer downloads Magento from [the mirror of Mage-OS](https://mirror.mage-os.org/), which needs no account.

### Release

The commits follow [Conventional Commits](https://www.conventionalcommits.org/). To publish a version, merge `main` into `stable`:

```bash
git switch stable
git merge main
git push
```

GitHub runs the tests, then chooses the number from the commits: `fix` changes `0.0.1`, `feat` changes `0.1.0`, and `feat!` changes `1.0.0`. It writes the changelog and creates the release. Packagist reads the new version from its tag.

## License

This module is released under the [MIT license](LICENSE).
