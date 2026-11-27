<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Identity\Models\StaffUser;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StaffUser> */
final class StaffUserFactory extends Factory
{
    protected $model = StaffUser::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'correct-horse-battery-staple',
        ];
    }
}
