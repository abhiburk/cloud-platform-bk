<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** An inbound rule on a public IP or network. */
final readonly class FirewallRuleSpec
{
    /** @param  list<string>  $sourceCidrs */
    public function __construct(
        public string $targetExternalId,
        public string $protocol,
        public ?int $startPort = null,
        public ?int $endPort = null,
        public array $sourceCidrs = ['0.0.0.0/0'],
    ) {}
}
