<?php

declare(strict_types=1);

namespace Modules\Identity\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Audit\Audit;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Creates a staff user for the Provider Admin (first owner during setup). */
final class CreateStaffUserCommand extends Command
{
    protected $signature = 'cloud-platform:staff:create {--name=} {--email=} {--password= : Avoid in shared shells; prompted when omitted}';

    protected $description = 'Create a Provider Admin staff user';

    public function handle(Audit $audit): int
    {
        $data = [
            'name' => $this->option('name') ?? text('Name', required: true),
            'email' => $this->option('email') ?? text('Email', required: true),
            'password' => $this->option('password') ?? password('Password (min. 12 characters)', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && StaffUser::query()->whereRaw('lower(email) = ?', [mb_strtolower($value)])->exists()) {
                    $fail('A staff user with this email already exists.');
                }
            }],
            'password' => ['required', 'string', Password::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        /** @var array{name: string, email: string, password: string} $valid */
        $valid = $validator->validated();

        $staff = DB::transaction(function () use ($valid, $audit): StaffUser {
            $staff = StaffUser::query()->create($valid);
            $audit->record('staff.created', $staff, ['email' => $staff->email]);

            return $staff;
        });

        $this->info("Staff user {$staff->email} created. Sign in at ".url('/admin'));

        return self::SUCCESS;
    }
}
