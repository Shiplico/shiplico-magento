# Shiplico for Magento 2

[![CI](https://github.com/Shiplico/shiplico-magento/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-magento/actions/workflows/ci.yml)

This module sends the paid orders of Magento Open Source and Adobe Commerce to [Shiplico](https://github.com/Shiplico) and creates the shipments with their tracking numbers.

## Requirements

- Magento 2.4.7 or later
- PHP 8.2 or later
- The [cron](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/cli/configure-cron-jobs) of Magento
- A shop in `https://`, to receive the tracking numbers
- A Shiplico plan that includes the API: Pro, Business or Scale

## Installation

```bash
composer config repositories.shiplico-php vcs https://github.com/Shiplico/shiplico-php
composer config repositories.shiplico-magento vcs https://github.com/Shiplico/shiplico-magento
composer require shiplico/shiplico-magento
bin/magento module:enable Shiplico_Connector
bin/magento setup:upgrade
```

In production mode, also run `bin/magento setup:di:compile`.

## Configuration

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the module.
2. Open **API keys** and create a key.
3. In Magento, open **Stores > Configuration > Sales > Shiplico**, paste the key, then save.

The module checks the key. It then asks Shiplico to send the tracking numbers to the shop. If a website or a store view has its own shop in Shiplico, choose it at the top of the page and give its key.
