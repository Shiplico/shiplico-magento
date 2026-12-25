<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The orders to send. An order has one row, so two changes make one call.
 */
class Queue extends AbstractDb
{
    protected function _construct()
    {
        $this->_init('shiplico_order', 'order_id');
    }

    public function add(int $orderId): void
    {
        $this->getConnection()->insertOnDuplicate(
            $this->getMainTable(),
            ['order_id' => $orderId, 'attempts' => 0, 'send_at' => gmdate('Y-m-d H:i:s')],
            ['attempts', 'send_at']
        );
    }
}
