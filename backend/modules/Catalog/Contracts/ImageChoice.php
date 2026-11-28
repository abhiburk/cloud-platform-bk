<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

final readonly class ImageChoice
{
    public function __construct(
        public string $id,
        public string $name,
        public string $osFamily,
        public string $templateExternalId,
    ) {}
}
