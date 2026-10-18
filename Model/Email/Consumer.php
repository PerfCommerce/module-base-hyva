<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;
use Psr\Log\LoggerInterface;

/**
 * Handler for the perfcommerce.email.send consumer.
 *
 * Never throws: Magento's consumer rejects a message without requeueing on any exception, so retries happen here.
 * A failed send is retried after each delay in $retryDelays (seconds), then logged and dropped. Invalid messages and
 * malformed payloads are logged and dropped without retrying.
 */
class Consumer
{
    /**
     * @param MessageSerializer $serializer
     * @param SyncSender $syncSender
     * @param State $appState
     * @param LogContext $logContext
     * @param LoggerInterface $logger PerfCommerce email log channel (see di.xml)
     * @param int[] $retryDelays Seconds to wait before each retry; the count is the number of retries
     */
    public function __construct(
        private readonly MessageSerializer $serializer,
        private readonly SyncSender $syncSender,
        private readonly State $appState,
        private readonly LogContext $logContext,
        private readonly LoggerInterface $logger,
        private readonly array $retryDelays = [2, 10]
    ) {
    }

    /**
     * Send one queued email.
     *
     * @param string $payload
     * @return void
     */
    public function process(string $payload): void
    {
        try {
            $message = $this->serializer->unserialize($payload);
        } catch (\InvalidArgumentException $e) {
            $this->logger->error('Queued email dropped: malformed payload.', ['exception' => $e]);
            return;
        }

        // Consumers run in the "global" area; render the frontend template in the frontend area.
        $this->appState->emulateAreaCode(Area::AREA_FRONTEND, fn () => $this->sendWithRetries($message));
    }

    /**
     * Send, retrying transient failures.
     *
     * @param EmailMessageInterface $message
     * @return void
     */
    private function sendWithRetries(EmailMessageInterface $message): void
    {
        $delays = array_values($this->retryDelays);
        for ($attempt = 1;; $attempt++) {
            try {
                $this->syncSender->send($message);
                return;
            } catch (InvalidMessageException $e) {
                $this->logger->error('Queued email dropped: invalid message.', $this->logContext->fromMessage($message)
                    + ['errors' => $e->getErrors()]);
                return;
            } catch (\Throwable $e) {
                $context = $this->logContext->fromMessage($message) + ['attempt' => $attempt, 'exception' => $e];
                if (!isset($delays[$attempt - 1])) {
                    $this->logger->error('Queued email dropped: sending failed after all attempts.', $context);
                    return;
                }
                $this->logger->warning('Queued email sending failed; will retry.', $context);
                $this->pause($delays[$attempt - 1]);
            }
        }
    }

    /**
     * Wait before the next attempt.
     *
     * @param int $seconds
     * @return void
     */
    private function pause(int $seconds): void
    {
        if ($seconds > 0) {
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- retry backoff in a CLI queue consumer
            sleep($seconds);
        }
    }
}
