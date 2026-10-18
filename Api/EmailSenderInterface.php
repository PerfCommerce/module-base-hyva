<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Api;

use PerfCommerce\Base\Api\Data\EmailMessageInterface;

/**
 * Sends a transactional email built from a Magento email template.
 *
 * Never throws for invalid messages or delivery failures: both are logged to var/log/perfcommerce_email.log,
 * so a storefront request is never broken by email problems.
 *
 * @api
 */
interface EmailSenderInterface
{
    /**
     * Send (or, in async mode, queue) the message.
     *
     * @param EmailMessageInterface $message
     * @return void
     */
    public function send(EmailMessageInterface $message): void;
}
