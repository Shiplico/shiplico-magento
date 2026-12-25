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

    /**
     * @return list<array{order_id: string, attempts: string, send_at: string, problems: string}>
     */
    public function getDue(int $limit): array
    {
        $select = $this->getConnection()->select()
            ->from($this->getMainTable())
            ->where('send_at <= ?', gmdate('Y-m-d H:i:s'))
            ->order('send_at')
            ->limit($limit);

        return $this->getConnection()->fetchAll($select);
    }

    /**
     * Removes the order from the queue, unless it changed since the call began.
     */
    public function finish(int $orderId, string $sendAt): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['attempts' => 0, 'send_at' => null],
            ['order_id = ?' => $orderId, 'send_at = ?' => $sendAt]
        );
    }

    public function delay(int $orderId, int $attempts, int $seconds): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['attempts' => $attempts, 'send_at' => gmdate('Y-m-d H:i:s', time() + $seconds)],
            ['order_id = ?' => $orderId]
        );
    }

    public function saveProblems(int $orderId, string $problems): void
    {
        $this->getConnection()->update($this->getMainTable(), ['problems' => $problems], ['order_id = ?' => $orderId]);
    }
}
