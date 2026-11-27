<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\PermissionSync;
use Modules\Identity\Application\StaffUsers;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Platform\Domain\Models\Installation;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Platform\Domain\Models\TenantDomain;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Audit\Audit;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * One-time setup (docs/PRODUCTION_DEPLOYMENT.md §3): installation identity, the provider tenant, its primary hostname
 * and the first owner. Glue between Platform and Identity, so it lives in app/. Refuses to run twice.
 */
final class InstallCommand extends Command
{
    protected $signature = 'cloud-platform:install
        {--name= : Provider organisation name}
        {--domain= : Primary hostname of portal and admin (default: host of APP_URL)}
        {--owner-name=} {--owner-email=} {--owner-password= : Avoid in shared shells; prompted when omitted}';

    protected $description = 'Set up this installation: provider tenant, primary domain and first owner';

    public function handle(PermissionSync $permissions, StaffUsers $staffUsers, TenantContext $context, Audit $audit): int
    {
        if (Installation::current() !== null) {
            $this->error('This installation is already set up.');

            return self::FAILURE;
        }

        $input = [
            'name' => $this->option('name') ?? text('Provider organisation name', required: true),
            'domain' => mb_strtolower((string) ($this->option('domain') ?? parse_url(config()->string('app.url'), PHP_URL_HOST))),
            'owner_name' => $this->option('owner-name') ?? text('Owner name', required: true),
            'owner_email' => $this->option('owner-email') ?? text('Owner email', required: true),
            'owner_password' => $this->option('owner-password') ?? password('Owner password (min. 12 characters)', required: true),
        ];

        try {
            /** @var array{name: string, domain: string, owner_name: string, owner_email: string, owner_password: string} $valid */
            $valid = Validator::make($input, [
                'name' => ['required', 'string', 'max:255'],
                'domain' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/'],
                'owner_name' => ['required', 'string', 'max:255'],
                'owner_email' => ['required', 'email', 'max:255'],
                'owner_password' => ['required', 'string', Password::min(12)],
            ])->validate();

            $tenant = DB::transaction(function () use ($valid, $permissions, $staffUsers, $context, $audit): Tenant {
                Installation::query()->create(['name' => $valid['name'], 'installed_at' => Date::now()]);
                $tenant = Tenant::query()->create(['name' => $valid['name'], 'slug' => Str::slug($valid['name']) ?: 'provider', 'status' => Tenant::STATUS_ACTIVE]);
                // The installer declares the primary hostname, so it is trusted (verified) from the start.
                TenantDomain::query()->create(['tenant_id' => $tenant->id, 'hostname' => $valid['domain'], 'is_primary' => true, 'verified_at' => Date::now()]);
                $permissions->sync();

                $context->run($tenant->id, function () use ($valid, $staffUsers, $audit, $tenant): void {
                    $staffUsers->create(['name' => $valid['owner_name'], 'email' => $valid['owner_email'], 'password' => $valid['owner_password']], PermissionCatalog::OWNER);
                    $audit->record('installation.created', $tenant, ['domain' => $valid['domain']]);
                });

                return $tenant;
            });
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info("Installed \"{$tenant->name}\". Sign in at http://{$input['domain']}/admin and set up your authenticator app.");

        return self::SUCCESS;
    }
}
