<?php

declare(strict_types=1);

namespace Shiplico\Connector\Test\Unit;

use Magento\Framework\App\CacheInterface;

class FakeCache implements CacheInterface
{
    /** @var array<string, string> */
    public array $items = [];

    public function getFrontend()
    {
        throw new \LogicException('The tests do not need it.');
    }

    public function load($identifier)
    {
        return $this->items[$identifier] ?? false;
    }

    public function save($data, $identifier, $tags = [], $lifeTime = null)
    {
        $this->items[$identifier] = $data;

        return true;
    }

    public function remove($identifier)
    {
        unset($this->items[$identifier]);

        return true;
    }

    public function clean($tags = [])
    {
        $this->items = [];

        return true;
    }
}
