# Shiplico for Magento 2

[![CI](https://github.com/Shiplico/shiplico-magento/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-magento/actions/workflows/ci.yml)

This module sends the paid orders of Magento Open Source and Adobe Commerce to [Shiplico](https://github.com/Shiplico) and creates the shipments with their tracking numbers.

## Requirements

- Magento 2.4.7 or later
- PHP 8.2 or later
- The [cron](https://experienceleague.adobe.com/en/docs/commerce-operations/configuration-guide/cli/configure-cron-jobs) of Magento
- A shop in `https://`, to receive the tracking numbers
- A Shiplico plan that includes the API: Pro, Business or Scale
