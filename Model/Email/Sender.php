<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use PerfCommerce\Base\Api\Data\AddressInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;
use PerfCommerce\Base\Api\EmailSenderInterface;
use Psr\Log\LoggerInterface;

/**
 * Public email sender: delivers the message and logs failures to the PerfCommerce email log instead of throwing.
 */
class Sender implements EmailSenderInterface
{
    /**
     * @param SyncSender $syncSender
     * @param LoggerInterface $logger PerfCommerce email log channel (see di.xml)
     */
    public function __construct(
        private readonly SyncSender $syncSender,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function send(EmailMessageInterface $message): void
    {
        try {
            $this->syncSender->send($message);
        } catch (InvalidMessageException $e) {
            $this->logger->error('Email not sent: invalid message.', $this->getLogContext($message) + [
                'errors' => $e->getErrors(),
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('Email sending failed.', $this->getLogContext($message) + [
                'exception' => $e,
            ]);
        }
    }

    /**
     * Log context with masked recipient addresses (enough to find the email, without logging full addresses).
     *
     * @param EmailMessageInterface $message
     * @return array<string, mixed>
     */
    private function getLogContext(EmailMessageInterface $message): array
    {
        return [
            'store_id' => $message->getStoreId(),
            'template' => $message->getTemplateIdentifier(),
            'sender' => $message->getSenderIdentity()->value,
            'to' => array_map($this->maskAddress(...), $message->getTo()),
        ];
    }

    /**
     * Mask the local part, e.g. "jane.doe@example.com" → "j***@example.com".
     *
     * @param AddressInterface $address
     * @return string
     */
    private function maskAddress(AddressInterface $address): string
    {
        $email = $address->getEmail();
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return '***';
        }

        return $email[0] . '***' . substr($email, $at);
    }
}
