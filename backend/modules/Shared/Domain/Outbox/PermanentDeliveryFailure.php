<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Outbox;

use RuntimeException;

/** Delivery cannot succeed by retrying (e.g. the external system rejected the payload). Marks the message failed. */
final class PermanentDeliveryFailure extends RuntimeException {}
