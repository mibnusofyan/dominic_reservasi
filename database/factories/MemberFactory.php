<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Member\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'password' => 'password',
            'remember_token' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '0812'.fake()->numerify('########'),
            'accepts_marketing' => false,
            'email_verified_at' => now(),
            'joined_at' => now()->toDateString(),
        ];
    }
}
