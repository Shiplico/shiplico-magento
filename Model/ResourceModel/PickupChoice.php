<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The pickup points that the buyers chose.
 */
class PickupChoice extends AbstractDb
{
    protected function _construct()
    {
        $this->_init('shiplico_pickup_choice', 'order_id');
    }

    /**
     * @return array{point: string, network: string, label: string}|null
     */
    public function find(int $orderId): ?array
    {
        $select = $this->getConnection()->select()
            ->from($this->getMainTable(), ['point', 'network', 'label'])
            ->where('order_id = ?', $orderId);

        return $this->getConnection()->fetchRow($select) ?: null;
    }

    /**
     * @param array{point: string, network: string, label: string}|null $choice
     */
    public function replace(int $orderId, ?array $choice): void
    {
        if ($choice === null) {
            $this->getConnection()->delete($this->getMainTable(), ['order_id = ?' => $orderId]);

            return;
        }

        $this->getConnection()->insertOnDuplicate(
            $this->getMainTable(),
            ['order_id' => $orderId] + $choice,
            ['point', 'network', 'label']
        );
    }
}
