<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use Magento\Framework\Exception\MailException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Mail\Template\SenderResolverInterface;
use Magento\Framework\Validator\EmailAddress as EmailAddressValidator;
use Magento\Store\Model\StoreManagerInterface;
use PerfCommerce\Base\Api\Data\AddressInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;

/**
 * Server-side checks run before a message is sent or queued.
 */
class MessageValidator
{
    /**
     * @param EmailAddressValidator $emailAddressValidator
     * @param StoreManagerInterface $storeManager
     * @param SenderResolverInterface $senderResolver
     */
    public function __construct(
        private readonly EmailAddressValidator $emailAddressValidator,
        private readonly StoreManagerInterface $storeManager,
        private readonly SenderResolverInterface $senderResolver
    ) {
    }

    /**
     * Validate the message.
     *
     * @param EmailMessageInterface $message
     * @return void
     * @throws InvalidMessageException With every problem found.
     */
    public function validate(EmailMessageInterface $message): void
    {
        $errors = $this->validateStore($message->getStoreId());
        if (!$errors) {
            // Resolving the sender reads store-scoped config, which throws for an unknown store.
            $errors = $this->validateSender($message);
        }

        if (trim($message->getTemplateIdentifier()) === '') {
            $errors[] = 'Template identifier is empty.';
        }
        if (!$message->getTo()) {
            $errors[] = 'At least one "to" recipient is required.';
        }

        $addresses = [
            'to' => $message->getTo(),
            'cc' => $message->getCc(),
            'bcc' => $message->getBcc(),
            'reply-to' => $message->getReplyTo() ? [$message->getReplyTo()] : [],
        ];
        foreach ($addresses as $type => $list) {
            foreach ($list as $address) {
                $errors = [...$errors, ...$this->validateAddress($address, $type)];
            }
        }

        if (!$this->isSerializable($message->getTemplateVars())) {
            $errors[] = 'Template variables may only contain scalars, null and arrays.';
        }

        if ($errors) {
            throw new InvalidMessageException($errors);
        }
    }

    /**
     * The store must be an existing store view (not the admin store).
     *
     * @param int $storeId
     * @return string[]
     */
    private function validateStore(int $storeId): array
    {
        if ($storeId <= 0) {
            return [sprintf('Store ID %d is not a store view.', $storeId)];
        }
        try {
            $this->storeManager->getStore($storeId);
        } catch (NoSuchEntityException) {
            return [sprintf('Store ID %d does not exist.', $storeId)];
        }

        return [];
    }

    /**
     * The sender identity must resolve to a valid address in the message's store.
     *
     * @param EmailMessageInterface $message
     * @return string[]
     */
    private function validateSender(EmailMessageInterface $message): array
    {
        $identity = $message->getSenderIdentity()->value;
        try {
            $sender = $this->senderResolver->resolve($identity, $message->getStoreId());
        } catch (MailException) {
            return [sprintf('Sender identity "%s" is not configured.', $identity)];
        }
        if (!$this->emailAddressValidator->isValid((string) $sender['email'])) {
            return [sprintf('Sender identity "%s" has an invalid email address.', $identity)];
        }

        return [];
    }

    /**
     * Address syntax, plus no control characters in the display name (header injection).
     *
     * @param AddressInterface $address
     * @param string $type
     * @return string[]
     */
    private function validateAddress(AddressInterface $address, string $type): array
    {
        $errors = [];
        if (!$this->emailAddressValidator->isValid($address->getEmail())) {
            $errors[] = sprintf('Invalid %s address "%s".', $type, $address->getEmail());
        }
        if ($address->getName() !== null && preg_match('/[\x00-\x1F\x7F]/', $address->getName())) {
            $errors[] = sprintf('The %s name for "%s" contains control characters.', $type, $address->getEmail());
        }

        return $errors;
    }

    /**
     * Whether the value is null, a scalar, or an array containing only those (recursively).
     *
     * @param mixed $value
     * @return bool
     */
    private function isSerializable(mixed $value): bool
    {
        if ($value === null || is_scalar($value)) {
            return true;
        }
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (!$this->isSerializable($item)) {
                return false;
            }
        }

        return true;
    }
}
