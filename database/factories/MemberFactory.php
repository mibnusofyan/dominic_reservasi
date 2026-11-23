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
            // Diisi kosong secara eksplisit, supaya model hasil factory memuat kolom ini seperti model dari
            // database; mode ketat Eloquent menolak membaca kolom yang tidak dimuat.
            'legacy_password' => null,
            'remember_token' => null,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '0812'.fake()->numerify('########'),
            'country_id' => null,
            'accepts_marketing' => false,
            'email_verified_at' => now(),
            'joined_at' => now()->toDateString(),
            'created_by_hotel_id' => null,
        ];
    }
}
