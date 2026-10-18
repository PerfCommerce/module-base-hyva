<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use Magento\Framework\MessageQueue\PublisherInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;

/**
 * Validates a message and publishes it to the perfcommerce.email.send queue.
 */
class AsyncPublisher
{
    public const TOPIC = 'perfcommerce.email.send';

    /**
     * @param MessageValidator $validator
     * @param MessageSerializer $serializer
     * @param PublisherInterface $publisher
     */
    public function __construct(
        private readonly MessageValidator $validator,
        private readonly MessageSerializer $serializer,
        private readonly PublisherInterface $publisher
    ) {
    }

    /**
     * Validate now (so invalid messages are reported in the request that made them), then queue.
     *
     * @param EmailMessageInterface $message
     * @return void
     * @throws InvalidMessageException
     */
    public function publish(EmailMessageInterface $message): void
    {
        $this->validator->validate($message);
        $this->publisher->publish(self::TOPIC, $this->serializer->serialize($message));
    }
}
