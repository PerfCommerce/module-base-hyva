<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Email;

use Magento\Framework\Serialize\Serializer\Json;
use PerfCommerce\Base\Api\Data\AddressInterfaceFactory;
use PerfCommerce\Base\Api\Data\EmailMessageInterfaceFactory;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\MessageSerializer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MessageSerializer::class)]
class MessageSerializerTest extends TestCase
{
    #[Test]
    public function roundTripsEveryField(): void
    {
        $message = new EmailMessage(
            storeId: 3,
            templateIdentifier: 'tpl',
            senderIdentity: SenderIdentity::Custom1,
            to: [new Address('a@example.com', 'Ä Ünïcode'), new Address('b@example.com')],
            templateVars: [
                'form' => ['title' => 'Contact', 'fields' => [['label' => 'Name', 'value' => null]]],
                'n' => 1.5,
            ],
            cc: [new Address('cc@example.com', 'CC')],
            bcc: [new Address('bcc@example.com')],
            replyTo: new Address('reply@example.com', 'Reply')
        );
        $serializer = $this->createSerializer();

        self::assertEquals($message, $serializer->unserialize($serializer->serialize($message)));
    }

    #[Test]
    public function roundTripsMessageWithoutOptionalParts(): void
    {
        $message = new EmailMessage(1, 'tpl', SenderIdentity::General, [new Address('a@example.com')]);
        $serializer = $this->createSerializer();

        self::assertEquals($message, $serializer->unserialize($serializer->serialize($message)));
    }

    #[Test]
    #[DataProvider('malformedPayloads')]
    public function rejectsMalformedPayload(string $payload): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->createSerializer()->unserialize($payload);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedPayloads(): array
    {
        $valid = [
            'version' => 1, 'store_id' => 1, 'template' => 't', 'vars' => [], 'sender' => 'general',
            'to' => [['a@example.com', null]], 'cc' => [], 'bcc' => [], 'reply_to' => null,
        ];

        return [
            'not json' => ['{nope'],
            'other version' => [json_encode(['version' => 2] + $valid)],
            'missing store' => [json_encode(array_diff_key($valid, ['store_id' => 0]))],
            'store as string' => [json_encode(['store_id' => '1'] + $valid)],
            'unknown sender' => [json_encode(['sender' => 'ceo'] + $valid)],
            'bad address' => [json_encode(['to' => [['a@example.com', 42]]] + $valid)],
        ];
    }

    private function createSerializer(): MessageSerializer
    {
        $messageFactory = $this->createStub(EmailMessageInterfaceFactory::class);
        $messageFactory->method('create')->willReturnCallback(
            static fn (array $args): EmailMessage => new EmailMessage(...$args)
        );
        $addressFactory = $this->createStub(AddressInterfaceFactory::class);
        $addressFactory->method('create')->willReturnCallback(
            static fn (array $args): Address => new Address(...$args)
        );

        return new MessageSerializer(new Json(), $messageFactory, $addressFactory);
    }
}
