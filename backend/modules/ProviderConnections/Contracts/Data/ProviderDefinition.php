<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** What a provider type is and which credentials / settings a connection of that type needs. */
final readonly class ProviderDefinition
{
    /**
     * @param  list<FieldDefinition>  $credentialFields
     * @param  list<FieldDefinition>  $configFields
     */
    public function __construct(
        public string $label,
        public array $credentialFields,
        public array $configFields = [],
    ) {}
}
