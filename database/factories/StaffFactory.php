<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<Staff>
 */
class StaffFactory extends Factory
{
    protected $model = Staff::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'remember_token' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withoutPassword(): static
    {
        return $this->state(['password' => null]);
    }

    public function superAdmin(): static
    {
        return $this->afterCreating(function (Staff $staff): void {
            Role::findOrCreate(Staff::SUPER_ADMIN, 'staff');
            $staff->assignRole(Staff::SUPER_ADMIN);
        });
    }
}
