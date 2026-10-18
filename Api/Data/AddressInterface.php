<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Api\Data;

/**
 * One email address with an optional display name.
 *
 * @api
 */
interface AddressInterface
{
    /**
     * Email address.
     *
     * @return string
     */
    public function getEmail(): string;

    /**
     * Display name, or null for none.
     *
     * @return string|null
     */
    public function getName(): ?string;
}
