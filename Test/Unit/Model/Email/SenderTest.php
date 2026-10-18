<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Email;

use Magento\Framework\Exception\MailException;
use Magento\Framework\Phrase;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Config;
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\AsyncPublisher;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\LogContext;
use PerfCommerce\Base\Model\Email\Sender;
use PerfCommerce\Base\Model\Email\SyncSender;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(Sender::class)]
#[CoversClass(LogContext::class)]
// setUp() builds every collaborator as a mock; each test sets expectations only on the ones it is about.
#[AllowMockObjectsWithoutExpectations]
class SenderTest extends TestCase
{
    /**
     * @var Config&MockObject
     */
    private $config;

    /**
     * @var AsyncPublisher&MockObject
     */
    private $asyncPublisher;

    /**
     * @var SyncSender&MockObject
     */
    private $syncSender;

    /**
     * @var LoggerInterface&MockObject
     */
    private $logger;

    /**
     * @var Sender
     */
    private $sender;

    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->asyncPublisher = $this->createMock(AsyncPublisher::class);
        $this->syncSender = $this->createMock(SyncSender::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->sender = new Sender(
            $this->config,
            $this->asyncPublisher,
            $this->syncSender,
            new LogContext(),
            $this->logger
        );
    }

    #[Test]
    public function sendsImmediatelyInSyncMode(): void
    {
        $message = $this->createMessage();
        $this->config->method('isEmailAsync')->willReturn(false);
        $this->asyncPublisher->expects(self::never())->method('publish');
        $this->syncSender->expects(self::once())->method('send')->with($message);
        $this->logger->expects(self::never())->method(self::anything());

        $this->sender->send($message);
    }

    #[Test]
    public function queuesInAsyncMode(): void
    {
        $message = $this->createMessage();
        $this->config->method('isEmailAsync')->willReturn(true);
        $this->asyncPublisher->expects(self::once())->method('publish')->with($message);
        $this->syncSender->expects(self::never())->method('send');
        $this->logger->expects(self::never())->method(self::anything());

        $this->sender->send($message);
    }

    #[Test]
    public function sendsSynchronouslyWhenQueueIsUnavailable(): void
    {
        $message = $this->createMessage();
        $this->config->method('isEmailAsync')->willReturn(true);
        $this->asyncPublisher->method('publish')->willThrowException(new \RuntimeException('DB gone'));
        $this->syncSender->expects(self::once())->method('send')->with($message);
        $this->logger->expects(self::once())->method('warning')
            ->with('Email could not be queued; sending synchronously.');

        $this->sender->send($message);
    }

    #[Test]
    public function doesNotFallBackToSyncForInvalidMessageInAsyncMode(): void
    {
        $this->config->method('isEmailAsync')->willReturn(true);
        $this->asyncPublisher->method('publish')->willThrowException(new InvalidMessageException(['Bad thing.']));
        $this->syncSender->expects(self::never())->method('send');
        $this->logger->expects(self::once())->method('error')->with('Email not sent: invalid message.');

        $this->sender->send($this->createMessage());
    }

    #[Test]
    public function logsValidationErrorsWithMaskedRecipientsInsteadOfThrowing(): void
    {
        $this->config->method('isEmailAsync')->willReturn(false);
        $this->syncSender->method('send')->willThrowException(new InvalidMessageException(['Bad thing.', 'Other.']));
        $this->logger->expects(self::once())->method('error')->with('Email not sent: invalid message.', [
            'store_id' => 2,
            'template' => 'tpl',
            'sender' => 'sales',
            'to' => ['j***@example.com', '***'],
            'errors' => ['Bad thing.', 'Other.'],
        ]);

        $this->sender->send($this->createMessage());
    }

    #[Test]
    public function logsDeliveryFailureInsteadOfThrowing(): void
    {
        $exception = new MailException(new Phrase('SMTP down'));
        $this->config->method('isEmailAsync')->willReturn(false);
        $this->syncSender->method('send')->willThrowException($exception);
        $this->logger->expects(self::once())->method('error')->with(
            'Email sending failed.',
            self::callback(static fn (array $context): bool => $context['exception'] === $exception
                && $context['template'] === 'tpl')
        );

        $this->sender->send($this->createMessage());
    }

    private function createMessage(): EmailMessage
    {
        return new EmailMessage(2, 'tpl', SenderIdentity::Sales, [
            new Address('jane.doe@example.com'),
            new Address('no-at-sign'),
        ]);
    }
}
