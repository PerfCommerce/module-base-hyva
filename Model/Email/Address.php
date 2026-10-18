<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use PerfCommerce\Base\Api\Data\AddressInterface;

/**
 * Immutable email address value object.
 */
class Address implements AddressInterface
{
    /**
     * @param string $email
     * @param string|null $name
     */
    public function __construct(
        private readonly string $email,
        private readonly ?string $name = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * @inheritDoc
     */
    public function getName(): ?string
    {
        return $this->name;
    }
}
