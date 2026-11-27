<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** One credential or configuration field a provider type needs, with Laravel validation rules. */
final readonly class FieldDefinition
{
    /** @param  list<string>  $rules */
    public function __construct(
        public string $name,
        public string $label,
        public array $rules = ['required', 'string'],
        public bool $secret = false,
        public ?string $help = null,
    ) {}
}
