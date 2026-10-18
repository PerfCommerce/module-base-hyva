<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Api\Data;

/**
 * A templated email to send. Create it with \PerfCommerce\Base\Api\Data\EmailMessageInterfaceFactory.
 *
 * Template variables must be scalars, null or (nested) arrays of those, so the message can be queued as JSON.
 * Pass IDs or plain data instead of models.
 *
 * @api
 */
interface EmailMessageInterface
{
    /**
     * Store view whose design, locale and sender identity are used.
     *
     * @return int
     */
    public function getStoreId(): int;

    /**
     * Email template: an identifier from email_templates.xml or a numeric admin template ID.
     *
     * @return string
     */
    public function getTemplateIdentifier(): string;

    /**
     * Template variables.
     *
     * @return array<string, mixed>
     */
    public function getTemplateVars(): array;

    /**
     * Store identity the email is sent from.
     *
     * @return SenderIdentity
     */
    public function getSenderIdentity(): SenderIdentity;

    /**
     * Recipients (at least one).
     *
     * @return AddressInterface[]
     */
    public function getTo(): array;

    /**
     * Carbon-copy recipients.
     *
     * @return AddressInterface[]
     */
    public function getCc(): array;

    /**
     * Blind carbon-copy recipients. Display names are not sent for BCC.
     *
     * @return AddressInterface[]
     */
    public function getBcc(): array;

    /**
     * Reply-To address, or null to reply to the sender.
     *
     * @return AddressInterface|null
     */
    public function getReplyTo(): ?AddressInterface;
}
