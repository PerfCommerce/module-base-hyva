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
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\Sender;
use PerfCommerce\Base\Model\Email\SyncSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(Sender::class)]
class SenderTest extends TestCase
{
    #[Test]
    public function sendsWithoutLoggingOnSuccess(): void
    {
        $message = $this->createMessage();
        $syncSender = $this->createMock(SyncSender::class);
        $syncSender->expects(self::once())->method('send')->with($message);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method(self::anything());

        (new Sender($syncSender, $logger))->send($message);
    }

    #[Test]
    public function logsValidationErrorsWithMaskedRecipientsInsteadOfThrowing(): void
    {
        $syncSender = $this->createStub(SyncSender::class);
        $syncSender->method('send')->willThrowException(new InvalidMessageException(['Bad thing.', 'Other thing.']));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with('Email not sent: invalid message.', [
            'store_id' => 2,
            'template' => 'tpl',
            'sender' => 'sales',
            'to' => ['j***@example.com', '***'],
            'errors' => ['Bad thing.', 'Other thing.'],
        ]);

        (new Sender($syncSender, $logger))->send($this->createMessage());
    }

    #[Test]
    public function logsDeliveryFailureInsteadOfThrowing(): void
    {
        $exception = new MailException(new Phrase('SMTP down'));
        $syncSender = $this->createStub(SyncSender::class);
        $syncSender->method('send')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            'Email sending failed.',
            self::callback(static fn (array $context): bool => $context['exception'] === $exception
                && $context['template'] === 'tpl')
        );

        (new Sender($syncSender, $logger))->send($this->createMessage());
    }

    private function createMessage(): EmailMessage
    {
        return new EmailMessage(2, 'tpl', SenderIdentity::Sales, [
            new Address('jane.doe@example.com'),
            new Address('no-at-sign'),
        ]);
    }
}
