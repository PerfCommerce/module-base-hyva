<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Test\Integration\Model\Email;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Mail\EmailMessageInterface as MailMessageInterface;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\MessageQueue\ConsumerFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Mail\Template\TransportBuilderMock;
use Magento\TestFramework\ObjectManager;
use PerfCommerce\Base\Api\Data\AddressInterfaceFactory;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterfaceFactory;
use PerfCommerce\Base\Api\Data\SenderIdentity;
use PerfCommerce\Base\Api\EmailSenderInterface;
use PerfCommerce\Base\Model\Email\AsyncPublisher;
use PerfCommerce\Base\Model\Email\Consumer;
use PerfCommerce\Base\Model\Email\Sender;
use PerfCommerce\Base\Model\Email\SyncSender;
use PHPUnit\Framework\TestCase;

/**
 * Sends the test email through EmailSenderInterface in sync mode and in async mode (queue + consumer).
 */
#[AppArea('frontend')]
#[DbIsolation(true)]
class SenderTest extends TestCase
{
    private const QUEUE = 'perfcommerce.email.send';

    /**
     * Instances rebuilt per test, so they pick up the stubbed TransportBuilderFactory.
     */
    private const SHARED_CLASSES = [
        EmailSenderInterface::class,
        Sender::class,
        SyncSender::class,
        AsyncPublisher::class,
        Consumer::class,
        TransportBuilderFactory::class,
    ];

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var TransportBuilderMock
     */
    private $transportBuilder;

    protected function setUp(): void
    {
        /** @var ObjectManager $objectManager */
        $objectManager = Bootstrap::getObjectManager();
        $this->objectManager = $objectManager;
        $this->transportBuilder = $this->objectManager->get(TransportBuilderMock::class);
        $this->transportBuilder->clean();

        // SyncSender creates a TransportBuilder per send; hand it the shared mock so the sent message can be read.
        $factory = $this->createStub(TransportBuilderFactory::class);
        $factory->method('create')->willReturn($this->transportBuilder);
        $this->resetSharedInstances();
        $this->objectManager->addSharedInstance($factory, TransportBuilderFactory::class);

        $this->deleteQueuedMessages();
    }

    protected function tearDown(): void
    {
        $this->resetSharedInstances();
        $this->transportBuilder->clean();
    }

    #[Config('perfcommerce_base/email/async', 0)]
    public function testSyncModeSendsDuringTheCall(): void
    {
        $this->objectManager->get(EmailSenderInterface::class)->send($this->createMessage('sync'));

        $this->assertTestEmailSent('sync');
        self::assertSame(0, $this->countQueuedMessages());
    }

    #[Config('perfcommerce_base/email/async', 1)]
    public function testAsyncModeQueuesAndConsumerSends(): void
    {
        $this->objectManager->get(EmailSenderInterface::class)->send($this->createMessage('async'));

        self::assertNull($this->transportBuilder->getSentMessage(), 'Nothing may be sent during the request.');
        self::assertSame(1, $this->countQueuedMessages());

        $this->objectManager->get(ConsumerFactory::class)->get(self::QUEUE)->process(1);

        $this->assertTestEmailSent('async');
        self::assertSame(0, $this->countQueuedMessages());
    }

    private function createMessage(string $mode): EmailMessageInterface
    {
        $address = $this->objectManager->get(AddressInterfaceFactory::class)
            ->create(['email' => 'jane.doe@example.com', 'name' => 'Jane Doe']);

        return $this->objectManager->get(EmailMessageInterfaceFactory::class)->create([
            'storeId' => 1,
            'templateIdentifier' => 'perfcommerce_base_test_email',
            'senderIdentity' => SenderIdentity::Support,
            'to' => [$address],
            'templateVars' => ['sent_at' => 'now', 'mode' => $mode],
        ]);
    }

    private function assertTestEmailSent(string $mode): void
    {
        /** @var MailMessageInterface|null $sent */
        $sent = $this->transportBuilder->getSentMessage();
        self::assertNotNull($sent, 'An email should have been sent.');
        self::assertStringStartsWith('PerfCommerce test email from', (string) $sent->getSubject());
        self::assertSame(['jane.doe@example.com'], array_map(static fn ($a) => $a->getEmail(), $sent->getTo()));
        self::assertSame(['support@example.com'], array_map(static fn ($a) => $a->getEmail(), $sent->getFrom()));
        // The body may be quoted-printable encoded (soft line breaks), so decode before searching it.
        self::assertStringContainsString('delivery mode: ' . $mode, quoted_printable_decode($sent->getBodyText()));
    }

    private function countQueuedMessages(): int
    {
        // queue_message_status.status: 2 new, 3 in progress, 5 retry required (Magento\MysqlMq\Model\QueueManagement).
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $select = $connection->select()
            ->from(['s' => $connection->getTableName('queue_message_status')], ['COUNT(*)'])
            ->join(['q' => $connection->getTableName('queue')], 'q.id = s.queue_id', [])
            ->where('q.name = ?', self::QUEUE)
            ->where('s.status IN (?)', [2, 3, 5]);

        return (int) $connection->fetchOne($select);
    }

    private function deleteQueuedMessages(): void
    {
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection();
        $queueId = $connection->fetchOne(
            $connection->select()->from($connection->getTableName('queue'), ['id'])->where('name = ?', self::QUEUE)
        );
        self::assertNotFalse($queueId, 'Queue ' . self::QUEUE . ' should exist (MysqlMq recurring setup).');
        $connection->delete($connection->getTableName('queue_message_status'), ['queue_id = ?' => $queueId]);
    }

    private function resetSharedInstances(): void
    {
        foreach (self::SHARED_CLASSES as $class) {
            $this->objectManager->removeSharedInstance($class);
        }
    }
}
