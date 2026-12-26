<?php

declare(strict_types=1);

namespace Shiplico\Connector\Controller\Pickup;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Shiplico\Connector\Model\PickupPoints;
use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\NotFoundException;
use Shiplico\PickupPoint;

/**
 * Answers to the map of the buyer at /shiplico/pickup/points.
 */
class Points implements HttpGetActionInterface, HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly JsonFactory $results,
        private readonly OrderRepositoryInterface $orders,
        private readonly PickupPoints $points
    ) {
    }

    public function execute(): Json
    {
        $order = $this->findOrder();
        if ($order === null) {
            return $this->answer([], 404);
        }

        try {
            return $this->request->isPost() ? $this->choose($order) : $this->find($order);
        } catch (ApiConnectionException | ApiErrorException) {
            return $this->answer([], 503);
        }
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Only the pages of the buyer know the code of the order.
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    private function find(Order $order): Json
    {
        if (!$this->points->canChange($order)) {
            return $this->answer(['status' => 'none']);
        }

        $postalCode = $this->choosePostalCode($order, $this->request->getParam('postalCode'));

        try {
            $points = $this->points->near($order, $postalCode);
        } catch (NotFoundException) {
            // The delivery mode does not go to a pickup point.
            return $this->answer(['status' => 'none']);
        }

        return $this->answer([
            'status' => 'choice',
            'points' => array_map(fn (PickupPoint $point): array => [
                'id' => $point->id,
                'name' => $point->name,
                'address' => $this->points->formatAddress($point),
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
            ], $points),
            'postalCode' => $postalCode,
            'chosen' => $this->points->getLabel($order),
        ]);
    }

    private function choose(Order $order): Json
    {
        if (!$this->points->canChange($order)) {
            return $this->answer([], 409);
        }

        $body = json_decode((string) $this->request->getContent(), true);
        $number = $body['point'] ?? null;

        // The browser of the buyer sends the number, so it must be one of the real points.
        foreach ($this->points->near($order, $this->choosePostalCode($order, $body['postalCode'] ?? null)) as $point) {
            if ($point->id === $number) {
                return $this->points->choose($order, $point)
                    ? $this->answer(['chosen' => $this->points->getLabel($order)])
                    : $this->answer([], 409);
            }
        }

        return $this->answer([], 422);
    }

    private function findOrder(): ?Order
    {
        try {
            $order = $this->orders->get((int) $this->request->getParam('order'));
        } catch (NoSuchEntityException) {
            return null;
        }

        $code = $this->request->getParam('code');
        $expected = $order instanceof Order ? (string) $order->getProtectCode() : '';

        return $expected !== '' && is_string($code) && hash_equals($expected, $code) ? $order : null;
    }

    private function choosePostalCode(Order $order, mixed $typed): string
    {
        return mb_substr(is_string($typed) ? trim($typed) : '', 0, 20)
            ?: (string) $order->getShippingAddress()?->getPostcode();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function answer(array $data, int $status = 200): Json
    {
        return $this->results->create()
            ->setHttpResponseCode($status)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setData($data);
    }
}
