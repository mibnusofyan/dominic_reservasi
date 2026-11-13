<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Hotel\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hotel>
 */
class HotelFactory extends Factory
{
    protected $model = Hotel::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('??????')),
            'name' => fake()->company().' Hotel',
            'offers_pickup' => false,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withDomain(string $host, bool $primary = true): static
    {
        return $this->afterCreating(function (Hotel $hotel) use ($host, $primary): void {
            $hotel->domains()->create(['host' => $host, 'is_primary' => $primary]);
        });
    }
}
