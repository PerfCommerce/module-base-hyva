<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use PerfCommerce\Base\Api\Data\EmailMessageInterface;
use PerfCommerce\Base\Api\EmailSenderInterface;
use PerfCommerce\Base\Model\Config;
use Psr\Log\LoggerInterface;

/**
 * Public email sender. Queues the message when async mode is on (Stores → Configuration → PerfCommerce → Base),
 * otherwise sends it immediately. Logs failures to the PerfCommerce email log instead of throwing.
 */
class Sender implements EmailSenderInterface
{
    /**
     * @param Config $config
     * @param AsyncPublisher $asyncPublisher
     * @param SyncSender $syncSender
     * @param LogContext $logContext
     * @param LoggerInterface $logger PerfCommerce email log channel (see di.xml)
     */
    public function __construct(
        private readonly Config $config,
        private readonly AsyncPublisher $asyncPublisher,
        private readonly SyncSender $syncSender,
        private readonly LogContext $logContext,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function send(EmailMessageInterface $message): void
    {
        try {
            if (!$this->config->isEmailAsync() || !$this->publish($message)) {
                $this->syncSender->send($message);
            }
        } catch (InvalidMessageException $e) {
            $this->logger->error('Email not sent: invalid message.', $this->logContext->fromMessage($message) + [
                'errors' => $e->getErrors(),
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Email sending failed.', $this->logContext->fromMessage($message) + [
                'exception' => $e,
            ]);
        }
    }

    /**
     * Queue the message; false when the queue itself is unavailable.
     *
     * The caller then sends synchronously instead of losing the email.
     *
     * @param EmailMessageInterface $message
     * @return bool
     * @throws InvalidMessageException
     */
    private function publish(EmailMessageInterface $message): bool
    {
        try {
            $this->asyncPublisher->publish($message);
            return true;
        } catch (InvalidMessageException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Email could not be queued; sending synchronously.',
                $this->logContext->fromMessage($message) + ['exception' => $e]
            );
            return false;
        }
    }
}
