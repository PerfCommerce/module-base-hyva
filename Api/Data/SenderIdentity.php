<?php
/**
 * Copyright © PerfCommerce. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace PerfCommerce\Base\Api\Data;

/**
 * Store email identities (Stores → Configuration → General → Store Email Addresses).
 *
 * Senders are always one of these, never a free-text address, so mail leaves from addresses the store's
 * SPF/DKIM setup covers.
 *
 * @api
 */
enum SenderIdentity: string
{
    case General = 'general';
    case Sales = 'sales';
    case Support = 'support';
    case Custom1 = 'custom1';
    case Custom2 = 'custom2';
}
