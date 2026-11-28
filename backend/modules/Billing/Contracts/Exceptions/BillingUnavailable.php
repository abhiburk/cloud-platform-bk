<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Exceptions;

use RuntimeException;

/** Billing could not answer (not configured, unreachable, timed out): try again later. */
final class BillingUnavailable extends RuntimeException {}
