<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Unit\Model\Email;

use Magento\Framework\Exception\MailException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Mail\Template\SenderResolverInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Validator\EmailAddress as EmailAddressValidator;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Model\Email\Address;
use PerfCommerce\Base\Model\Email\EmailMessage;
use PerfCommerce\Base\Model\Email\InvalidMessageException;
use PerfCommerce\Base\Model\Email\MessageValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MessageValidator::class)]
#[CoversClass(InvalidMessageException::class)]
class MessageValidatorTest extends TestCase
{
    #[Test]
    public function acceptsValidMessage(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createValidator()->validate($this->createMessage([
            'templateVars' => ['name' => 'Jane', 'lines' => [['qty' => 2, 'sku' => 'A'], null, true, 1.5]],
            'cc' => [new Address('cc@example.com', 'CC')],
            'bcc' => [new Address('bcc@example.com')],
            'replyTo' => new Address('reply@example.com', 'Reply'),
        ]));
    }

    /**
     * @param array<string, mixed> $overrides
     * @param string[] $expectedErrors
     */
    #[Test]
    #[DataProvider('invalidMessages')]
    public function reportsEveryProblem(array $overrides, array $expectedErrors): void
    {
        try {
            $this->createValidator()->validate($this->createMessage($overrides));
            self::fail('InvalidMessageException expected.');
        } catch (InvalidMessageException $e) {
            self::assertSame($expectedErrors, $e->getErrors());
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, string[]}>
     */
    public static function invalidMessages(): array
    {
        return [
            'admin store' => [['storeId' => 0], ['Store ID 0 is not a store view.']],
            'unknown store skips sender check, still checks addresses' => [
                ['storeId' => 99, 'to' => [new Address('not-an-email')]],
                ['Store ID 99 does not exist.', 'Invalid to address "not-an-email".'],
            ],
            'empty template' => [['templateIdentifier' => ' '], ['Template identifier is empty.']],
            'no recipients' => [['to' => []], ['At least one "to" recipient is required.']],
            'bad cc, bcc and reply-to' => [
                [
                    'cc' => [new Address('cc@')],
                    'bcc' => [new Address('@example.com')],
                    'replyTo' => new Address('reply'),
                ],
                [
                    'Invalid cc address "cc@".',
                    'Invalid bcc address "@example.com".',
                    'Invalid reply-to address "reply".',
                ],
            ],
            'header injection in name' => [
                ['to' => [new Address('jane@example.com', "Jane\r\nBcc: evil@example.com")]],
                ['The to name for "jane@example.com" contains control characters.'],
            ],
            'object in template vars' => [
                ['templateVars' => ['nested' => ['order' => new \stdClass()]]],
                ['Template variables may only contain scalars, null and arrays.'],
            ],
            'unconfigured sender identity' => [
                ['senderIdentity' => SenderIdentity::Custom2],
                ['Sender identity "custom2" is not configured.'],
            ],
            'sender identity with invalid address' => [
                ['senderIdentity' => SenderIdentity::Custom1],
                ['Sender identity "custom1" has an invalid email address.'],
            ],
        ];
    }

    private function createValidator(): MessageValidator
    {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(
            fn (int $id): StoreInterface => $id === 1
                ? $this->createStub(StoreInterface::class)
                : throw new NoSuchEntityException(new Phrase('No such store.'))
        );

        $senderResolver = $this->createStub(SenderResolverInterface::class);
        $senderResolver->method('resolve')->willReturnCallback(
            static fn (string $identity): array => match ($identity) {
                'custom2' => throw new MailException(new Phrase('Invalid sender data')),
                'custom1' => ['name' => 'Custom 1', 'email' => 'not an address'],
                default => ['name' => 'Owner', 'email' => 'owner@example.com'],
            }
        );

        return new MessageValidator(new EmailAddressValidator(), $storeManager, $senderResolver);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createMessage(array $overrides = []): EmailMessage
    {
        $args = $overrides + [
            'storeId' => 1,
            'templateIdentifier' => 'perfcommerce_base_test_email',
            'senderIdentity' => SenderIdentity::General,
            'to' => [new Address('jane@example.com', 'Jane')],
        ];

        return new EmailMessage(...$args);
    }
}
