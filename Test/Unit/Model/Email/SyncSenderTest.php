<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Email;

use Magento\Framework\Exception\MailException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Mail\TransportInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Translate\Inline\StateInterface as InlineTranslation;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\MessageValidator;
use PerfCommerce\Base\Model\Email\SyncSender;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(SyncSender::class)]
#[CoversClass(EmailMessage::class)]
#[CoversClass(Address::class)]
// setUp() builds every collaborator as a mock; each test sets expectations only on the ones it is about.
#[AllowMockObjectsWithoutExpectations]
class SyncSenderTest extends TestCase
{
    /**
     * @var MessageValidator&MockObject
     */
    private $validator;

    /**
     * @var TransportBuilderFactory&MockObject
     */
    private $transportBuilderFactory;

    /**
     * @var TransportBuilder&MockObject
     */
    private $transportBuilder;

    /**
     * @var TransportInterface&MockObject
     */
    private $transport;

    /**
     * @var InlineTranslation&MockObject
     */
    private $inlineTranslation;

    /**
     * @var SyncSender
     */
    private SyncSender $syncSender;

    protected function setUp(): void
    {
        $this->validator = $this->createMock(MessageValidator::class);
        $this->transportBuilderFactory = $this->createMock(TransportBuilderFactory::class);
        $this->transportBuilder = $this->createMock(TransportBuilder::class);
        $this->transport = $this->createMock(TransportInterface::class);
        $this->inlineTranslation = $this->createMock(InlineTranslation::class);

        foreach (['setTemplateIdentifier', 'setTemplateOptions', 'setTemplateVars', 'setFromByScope', 'addTo', 'addCc',
                     'addBcc', 'setReplyTo'] as $method) {
            $this->transportBuilder->method($method)->willReturnSelf();
        }

        $this->syncSender = new SyncSender($this->validator, $this->transportBuilderFactory, $this->inlineTranslation);
    }

    #[Test]
    public function buildsAndSendsMessageWithStoreScopedTemplateAndSender(): void
    {
        $message = new EmailMessage(
            storeId: 3,
            templateIdentifier: 'some_template',
            senderIdentity: SenderIdentity::Support,
            to: [new Address('a@example.com', 'A'), new Address('b@example.com')],
            templateVars: ['k' => 'v'],
            cc: [new Address('cc@example.com', 'CC')],
            bcc: [new Address('bcc@example.com', 'Hidden name')],
            replyTo: new Address('reply@example.com', 'Reply')
        );

        $this->validator->expects(self::once())->method('validate')->with($message);
        $this->transportBuilderFactory->expects(self::once())->method('create')->willReturn($this->transportBuilder);
        $this->transportBuilder->expects(self::once())->method('setTemplateIdentifier')->with('some_template');
        $this->transportBuilder->expects(self::once())->method('setTemplateOptions')
            ->with(['area' => 'frontend', 'store' => 3]);
        $this->transportBuilder->expects(self::once())->method('setTemplateVars')->with(['k' => 'v']);
        $this->transportBuilder->expects(self::once())->method('setFromByScope')->with('support', 3);
        $toCalls = [];
        $this->transportBuilder->expects(self::exactly(2))->method('addTo')
            ->willReturnCallback(function (string $email, string $name) use (&$toCalls) {
                $toCalls[] = [$email, $name];
                return $this->transportBuilder;
            });
        $this->transportBuilder->expects(self::once())->method('addCc')->with('cc@example.com', 'CC');
        // BCC never carries a display name.
        $this->transportBuilder->expects(self::once())->method('addBcc')->with('bcc@example.com');
        $this->transportBuilder->expects(self::once())->method('setReplyTo')->with('reply@example.com', 'Reply');
        $this->transportBuilder->expects(self::once())->method('getTransport')->willReturn($this->transport);
        $this->transport->expects(self::once())->method('sendMessage');
        $this->inlineTranslation->expects(self::once())->method('suspend');
        $this->inlineTranslation->expects(self::once())->method('resume');

        $this->syncSender->send($message);

        self::assertSame([['a@example.com', 'A'], ['b@example.com', '']], $toCalls);
    }

    #[Test]
    public function doesNotTouchTransportWhenValidationFails(): void
    {
        $this->validator->method('validate')->willThrowException(new InvalidMessageException(['bad']));
        $this->transportBuilderFactory->expects(self::never())->method('create');
        $this->inlineTranslation->expects(self::never())->method('suspend');

        $this->expectException(InvalidMessageException::class);
        $this->syncSender->send($this->createMessage());
    }

    #[Test]
    public function resumesInlineTranslationWhenSendingFails(): void
    {
        $this->transportBuilderFactory->method('create')->willReturn($this->transportBuilder);
        $this->transportBuilder->method('getTransport')->willReturn($this->transport);
        $this->transport->method('sendMessage')->willThrowException(new MailException(new Phrase('SMTP down')));
        $this->inlineTranslation->expects(self::once())->method('suspend');
        $this->inlineTranslation->expects(self::once())->method('resume');

        $this->expectException(MailException::class);
        $this->syncSender->send($this->createMessage());
    }

    #[Test]
    public function usesFreshTransportBuilderForEverySend(): void
    {
        $this->transportBuilderFactory->expects(self::exactly(2))->method('create')
            ->willReturn($this->transportBuilder);
        $this->transportBuilder->method('getTransport')->willReturn($this->transport);

        $this->syncSender->send($this->createMessage());
        $this->syncSender->send($this->createMessage());
    }

    private function createMessage(): EmailMessage
    {
        return new EmailMessage(1, 'some_template', SenderIdentity::General, [new Address('a@example.com')]);
    }
}
