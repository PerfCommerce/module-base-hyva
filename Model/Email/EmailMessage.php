<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use PerfCommerce\Base\Api\Data\AddressInterface;
use PerfCommerce\Base\Api\Data\EmailMessageInterface;
use PerfCommerce\Base\Api\Data\SenderIdentity;

/**
 * Immutable email message value object. Content is checked by MessageValidator at send time.
 */
class EmailMessage implements EmailMessageInterface
{
    /**
     * @param int $storeId
     * @param string $templateIdentifier
     * @param SenderIdentity $senderIdentity
     * @param AddressInterface[] $to
     * @param mixed[] $templateVars
     * @param AddressInterface[] $cc
     * @param AddressInterface[] $bcc
     * @param AddressInterface|null $replyTo
     */
    public function __construct(
        private readonly int $storeId,
        private readonly string $templateIdentifier,
        private readonly SenderIdentity $senderIdentity,
        private readonly array $to,
        private readonly array $templateVars = [],
        private readonly array $cc = [],
        private readonly array $bcc = [],
        private readonly ?AddressInterface $replyTo = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getStoreId(): int
    {
        return $this->storeId;
    }

    /**
     * @inheritDoc
     */
    public function getTemplateIdentifier(): string
    {
        return $this->templateIdentifier;
    }

    /**
     * @inheritDoc
     */
    public function getTemplateVars(): array
    {
        return $this->templateVars;
    }

    /**
     * @inheritDoc
     */
    public function getSenderIdentity(): SenderIdentity
    {
        return $this->senderIdentity;
    }

    /**
     * @inheritDoc
     */
    public function getTo(): array
    {
        return $this->to;
    }

    /**
     * @inheritDoc
     */
    public function getCc(): array
    {
        return $this->cc;
    }

    /**
     * @inheritDoc
     */
    public function getBcc(): array
    {
        return $this->bcc;
    }

    /**
     * @inheritDoc
     */
    public function getReplyTo(): ?AddressInterface
    {
        return $this->replyTo;
    }
}
