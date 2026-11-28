<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts\Provisioning;

/** Registry of provisioners by catalog category. */
final class Provisioners
{
    /** @var array<string, Provisioner> */
    private array $provisioners = [];

    public function register(Provisioner $provisioner): void
    {
        $this->provisioners[$provisioner->category()] = $provisioner;
    }

    public function for(string $category): ?Provisioner
    {
        return $this->provisioners[$category] ?? null;
    }
}
