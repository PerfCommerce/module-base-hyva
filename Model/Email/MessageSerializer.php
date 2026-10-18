<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use Magento\Framework\Serialize\Serializer\Json;
use PerfCommerce\Base\Api\Data\AddressInterface;
use PerfCommerce\Base\Api\Data\AddressInterfaceFactory;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterfaceFactory;
use PerfCommerce\Base\Api\Data\SenderIdentity;

/**
 * JSON round-trip of an email message for the perfcommerce.email.send queue.
 */
class MessageSerializer
{
    public const VERSION = 1;

    /**
     * @param Json $json
     * @param EmailMessageInterfaceFactory $emailMessageFactory
     * @param AddressInterfaceFactory $addressFactory
     */
    public function __construct(
        private readonly Json $json,
        private readonly EmailMessageInterfaceFactory $emailMessageFactory,
        private readonly AddressInterfaceFactory $addressFactory
    ) {
    }

    /**
     * Serialise the message.
     *
     * @param EmailMessageInterface $message
     * @return string
     */
    public function serialize(EmailMessageInterface $message): string
    {
        $replyTo = $message->getReplyTo();

        return (string) $this->json->serialize([
            'version' => self::VERSION,
            'store_id' => $message->getStoreId(),
            'template' => $message->getTemplateIdentifier(),
            'vars' => $message->getTemplateVars(),
            'sender' => $message->getSenderIdentity()->value,
            'to' => $this->serializeAddresses($message->getTo()),
            'cc' => $this->serializeAddresses($message->getCc()),
            'bcc' => $this->serializeAddresses($message->getBcc()),
            'reply_to' => $replyTo ? $this->serializeAddresses([$replyTo])[0] : null,
        ]);
    }

    /**
     * Rebuild a message from a queue payload.
     *
     * @param string $payload
     * @return EmailMessageInterface
     * @throws \InvalidArgumentException When the payload is not a valid serialised message.
     */
    public function unserialize(string $payload): EmailMessageInterface
    {
        $data = $this->json->unserialize($payload);
        if (!is_array($data) || ($data['version'] ?? null) !== self::VERSION) {
            throw new \InvalidArgumentException('Unsupported email payload version.');
        }
        foreach (['store_id' => 'is_int', 'template' => 'is_string', 'vars' => 'is_array', 'sender' => 'is_string',
                     'to' => 'is_array', 'cc' => 'is_array', 'bcc' => 'is_array'] as $key => $check) {
            if (!isset($data[$key]) || !$check($data[$key])) {
                throw new \InvalidArgumentException(sprintf('Email payload field "%s" is missing or invalid.', $key));
            }
        }
        $sender = SenderIdentity::tryFrom($data['sender'])
            ?? throw new \InvalidArgumentException(sprintf('Unknown sender identity "%s".', $data['sender']));

        return $this->emailMessageFactory->create([
            'storeId' => $data['store_id'],
            'templateIdentifier' => $data['template'],
            'senderIdentity' => $sender,
            'to' => $this->unserializeAddresses($data['to']),
            'templateVars' => $data['vars'],
            'cc' => $this->unserializeAddresses($data['cc']),
            'bcc' => $this->unserializeAddresses($data['bcc']),
            'replyTo' => isset($data['reply_to']) ? $this->unserializeAddresses([$data['reply_to']])[0] : null,
        ]);
    }

    /**
     * Addresses as [email, name] pairs.
     *
     * @param AddressInterface[] $addresses
     * @return array<int, array{0: string, 1: string|null}>
     */
    private function serializeAddresses(array $addresses): array
    {
        return array_map(
            static fn (AddressInterface $address): array => [$address->getEmail(), $address->getName()],
            array_values($addresses)
        );
    }

    /**
     * Rebuild addresses from [email, name] pairs.
     *
     * @param mixed[] $pairs
     * @return AddressInterface[]
     * @throws \InvalidArgumentException
     */
    private function unserializeAddresses(array $pairs): array
    {
        $addresses = [];
        foreach ($pairs as $pair) {
            if (!is_array($pair) || !is_string($pair[0] ?? null)
                || !(($pair[1] ?? null) === null || is_string($pair[1]))
            ) {
                throw new \InvalidArgumentException('Invalid address in email payload.');
            }
            $addresses[] = $this->addressFactory->create(['email' => $pair[0], 'name' => $pair[1] ?? null]);
        }

        return $addresses;
    }
}
