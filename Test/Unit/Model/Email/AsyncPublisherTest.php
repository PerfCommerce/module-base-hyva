<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Email;

use Magento\Framework\MessageQueue\PublisherInterface;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\AsyncPublisher;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\MessageSerializer;
use PerfCommerce\Base\Model\Email\MessageValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AsyncPublisher::class)]
class AsyncPublisherTest extends TestCase
{
    #[Test]
    public function validatesThenPublishesSerialisedMessage(): void
    {
        $message = new EmailMessage(1, 'tpl', SenderIdentity::General, [new Address('a@example.com')]);
        $validator = $this->createMock(MessageValidator::class);
        $validator->expects(self::once())->method('validate')->with($message);
        $serializer = $this->createStub(MessageSerializer::class);
        $serializer->method('serialize')->willReturn('{"payload":1}');
        $publisher = $this->createMock(PublisherInterface::class);
        $publisher->expects(self::once())->method('publish')->with('perfcommerce.email.send', '{"payload":1}');

        (new AsyncPublisher($validator, $serializer, $publisher))->publish($message);
    }

    #[Test]
    public function doesNotQueueInvalidMessage(): void
    {
        $validator = $this->createStub(MessageValidator::class);
        $validator->method('validate')->willThrowException(new InvalidMessageException(['bad']));
        $publisher = $this->createMock(PublisherInterface::class);
        $publisher->expects(self::never())->method('publish');

        $this->expectException(InvalidMessageException::class);
        (new AsyncPublisher($validator, $this->createStub(MessageSerializer::class), $publisher))
            ->publish(new EmailMessage(1, 'tpl', SenderIdentity::General, []));
    }
}
