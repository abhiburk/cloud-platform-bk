<?php

declare(strict_types=1);

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Application\StaffUsers;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/** Adds a staff user to a tenant (the only tenant by default). First owner: use cloud-platform:install. */
final class CreateStaffUserCommand extends Command
{
    protected $signature = 'cloud-platform:staff:create
        {--tenant= : Tenant slug (default: the only tenant)}
        {--name=} {--email=} {--role= : owner, admin, operator, support_agent, read_only}
        {--password= : Avoid in shared shells; prompted when omitted}';

    protected $description = 'Create a Provider Admin staff user';

    public function handle(StaffUsers $staffUsers, TenantContext $context): int
    {
        $tenants = DB::table('tenants')->when($this->option('tenant'), fn ($q) => $q->where('slug', $this->option('tenant')))->pluck('id');
        if ($tenants->count() !== 1) {
            $this->error($tenants->isEmpty() ? 'No such tenant. Run cloud-platform:install first.' : 'Several tenants exist: pass --tenant=<slug>.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->option('name') ?? text('Name', required: true),
            'email' => $this->option('email') ?? text('Email', required: true),
            'password' => $this->option('password') ?? password('Password (min. 12 characters)', required: true),
        ];
        $role = $this->option('role') ?? select('Role', array_keys(PermissionCatalog::STAFF_ROLES), 'admin');

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(12)],
        ]);

        try {
            /** @var array{name: string, email: string, password: string} $valid */
            $valid = $validator->validate();
            $staff = $context->run(Scalar::string($tenants->first()), fn () => $staffUsers->create($valid, Scalar::string($role)));
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->info("Staff user {$staff->email} ({$role}) created. They set up an authenticator app at first sign-in: ".url('/admin'));

        return self::SUCCESS;
    }
}
