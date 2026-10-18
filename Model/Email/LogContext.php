<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use PerfCommerce\Base\Api\Data\AddressInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;

/**
 * Builds the log context for an email: enough to identify it, without logging full addresses.
 */
class LogContext
{
    /**
     * Store, template, sender identity and masked "to" addresses.
     *
     * @param EmailMessageInterface $message
     * @return array<string, mixed>
     */
    public function fromMessage(EmailMessageInterface $message): array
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
