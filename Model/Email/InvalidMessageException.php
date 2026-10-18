<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Model\Email;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

/**
 * Thrown when an email message fails validation; carries every problem found.
 */
class InvalidMessageException extends LocalizedException
{
    /**
     * @param string[] $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(new Phrase('Invalid email message: %1', [implode('; ', $errors)]));
    }

    /**
     * Validation problems, one sentence each.
     *
     * @return string[]
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
