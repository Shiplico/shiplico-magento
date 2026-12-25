<?php

declare(strict_types=1);

namespace Shiplico\Connector\Model;

use Magento\Framework\Phrase;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\ScopeInterface;
use Shiplico\Connector\Model\ResourceModel\Queue;
use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\Exception\RateLimitException;
use Shiplico\Problem;

/**
 * Sends one order of the queue.
 */
class OrderSender
{
    /** The number of seconds before each new attempt. */
    private const DELAYS = [60, 300, 1800, 7200, 21600];

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly OrderStatusHistoryRepositoryInterface $comments,
        private readonly OrderDescriber $describer,
        private readonly Settings $settings,
        private readonly ClientFactory $clients,
        private readonly Queue $queue
    ) {
    }

    /**
     * @param array{order_id: string, attempts: string, send_at: string, problems: string} $row
     */
    public function send(array $row): void
    {
        /** @var Order $order */
        $order = $this->orders->get((int) $row['order_id']);
        $orderId = (int) $order->getEntityId();
        $key = $this->settings->getApiKey(ScopeInterface::SCOPE_STORE, $order->getStoreId());
        if ($key === '' || !$this->describer->isWaiting($order)) {
            $this->queue->finish($orderId, $row['send_at']);

            return;
        }

        try {
            $answer = $this->clients->create($key)->orders->send((string) $orderId, $this->describer->describe($order));
            $this->tellProblems($order, $answer->problems, $row['problems']);
        } catch (ConflictException) {
            // The order is in a batch or has a label in Shiplico, so the change comes too late.
            $this->queue->finish($orderId, $row['send_at']);

            return;
        } catch (ApiConnectionException | ApiErrorException $exception) {
            if ($this->mustTryAgain($exception) && isset(self::DELAYS[$row['attempts']])) {
                $delay = self::DELAYS[$row['attempts']];
                $this->queue->delay($orderId, $row['attempts'] + 1, max($delay, $exception->retryAfter ?? 0));

                return;
            }
            $this->comment($order, __('The order did not reach Shiplico. %1', $exception->getMessage()));
        }

        $this->queue->finish($orderId, $row['send_at']);
    }

    private function mustTryAgain(ApiConnectionException|ApiErrorException $exception): bool
    {
        return !$exception instanceof ApiErrorException
            || $exception instanceof RateLimitException
            || $exception->status >= 500;
    }

    /**
     * Writes what stops the order in a comment, once for each list of problems.
     *
     * @param list<Problem> $problems
     */
    private function tellProblems(Order $order, array $problems, string $known): void
    {
        $blocking = array_filter($problems, static fn (Problem $problem): bool => $problem->blocking);
        $codes = implode(',', array_map(static fn (Problem $problem): string => $problem->code, $blocking));
        if ($codes === $known) {
            return;
        }

        $this->queue->saveProblems((int) $order->getEntityId(), $codes);
        if ($blocking) {
            $lines = array_map(
                static fn (Problem $problem): string => sprintf('- %s: %s', $problem->field, $problem->action),
                $blocking
            );
            $this->comment($order, __("Shiplico needs a correction before the shipment:\n%1", implode("\n", $lines)));
        }
    }

    /**
     * Saves the comment alone, because saving the order puts it in the queue again.
     */
    private function comment(Order $order, Phrase $text): void
    {
        $this->comments->save($order->addCommentToStatusHistory($text->render()));
    }
}
