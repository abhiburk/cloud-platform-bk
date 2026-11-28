<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Exceptions;

use RuntimeException;

/** Billing answered no (unknown customer, no price, invalid subscription…): retrying does not help. */
final class BillingRefused extends RuntimeException {}
