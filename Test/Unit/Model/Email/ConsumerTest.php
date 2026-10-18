<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Email;

use Magento\Framework\App\State;
use Magento\Framework\Exception\MailException;
use Magento\Framework\Phrase;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\Consumer;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\LogContext;
use PerfCommerce\Base\Model\Email\MessageSerializer;
use PerfCommerce\Base\Model\Email\SyncSender;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(Consumer::class)]
// setUp() builds every collaborator as a mock; each test sets expectations only on the ones it is about.
#[AllowMockObjectsWithoutExpectations]
class ConsumerTest extends TestCase
{
    /**
     * @var MessageSerializer&MockObject
     */
    private $serializer;

    /**
     * @var SyncSender&MockObject
     */
    private $syncSender;

    /**
     * @var State&MockObject
     */
    private $appState;

    /**
     * @var LoggerInterface&MockObject
     */
    private $logger;

    /**
     * @var EmailMessage
     */
    private $message;

    protected function setUp(): void
    {
        $this->message = new EmailMessage(1, 'tpl', SenderIdentity::General, [new Address('jane@example.com')]);
        $this->serializer = $this->createMock(MessageSerializer::class);
        $this->serializer->method('unserialize')->willReturn($this->message);
        $this->syncSender = $this->createMock(SyncSender::class);
        $this->appState = $this->createMock(State::class);
        $this->appState->method('emulateAreaCode')
            ->willReturnCallback(static fn (string $area, callable $callback) => $callback());
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    #[Test]
    public function sendsInFrontendAreaWithoutLogging(): void
    {
        $this->appState->expects(self::once())->method('emulateAreaCode')->with('frontend');
        $this->syncSender->expects(self::once())->method('send')->with($this->message);
        $this->logger->expects(self::never())->method(self::anything());

        $this->createConsumer([0, 0])->process('{}');
    }

    #[Test]
    public function retriesTransientFailureThenSucceeds(): void
    {
        $attempts = 0;
        $this->syncSender->expects(self::exactly(2))->method('send')->willReturnCallback(
            static function () use (&$attempts): void {
                if (++$attempts === 1) {
                    throw new MailException(new Phrase('SMTP down'));
                }
            }
        );
        $this->logger->expects(self::once())->method('warning')->with(
            'Queued email sending failed; will retry.',
            self::callback(static fn (array $context): bool => $context['attempt'] === 1
                && $context['to'] === ['j***@example.com'])
        );
        $this->logger->expects(self::never())->method('error');

        $this->createConsumer([0, 0])->process('{}');
    }

    #[Test]
    public function dropsAfterAllAttemptsWithoutThrowing(): void
    {
        $this->syncSender->expects(self::exactly(3))->method('send')
            ->willThrowException(new MailException(new Phrase('SMTP down')));
        $this->logger->expects(self::exactly(2))->method('warning');
        $this->logger->expects(self::once())->method('error')->with(
            'Queued email dropped: sending failed after all attempts.',
            self::callback(static fn (array $context): bool => $context['attempt'] === 3)
        );

        $this->createConsumer([0, 0])->process('{}');
    }

    #[Test]
    public function doesNotRetryInvalidMessage(): void
    {
        $this->syncSender->expects(self::once())->method('send')
            ->willThrowException(new InvalidMessageException(['Store ID 9 does not exist.']));
        $this->logger->expects(self::once())->method('error')->with(
            'Queued email dropped: invalid message.',
            self::callback(static fn (array $context): bool => $context['errors'] === ['Store ID 9 does not exist.'])
        );

        $this->createConsumer([0, 0])->process('{}');
    }

    #[Test]
    public function dropsMalformedPayload(): void
    {
        $serializer = $this->createStub(MessageSerializer::class);
        $serializer->method('unserialize')->willThrowException(new \InvalidArgumentException('bad'));
        $this->syncSender->expects(self::never())->method('send');
        $this->logger->expects(self::once())->method('error')->with('Queued email dropped: malformed payload.');

        (new Consumer($serializer, $this->syncSender, $this->appState, new LogContext(), $this->logger, [0]))
            ->process('{nope');
    }

    /**
     * @param int[] $retryDelays
     */
    private function createConsumer(array $retryDelays): Consumer
    {
        return new Consumer(
            $this->serializer,
            $this->syncSender,
            $this->appState,
            new LogContext(),
            $this->logger,
            $retryDelays
        );
    }
}
