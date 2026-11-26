<?php

namespace Database\Factories;

use App\Models\KurikulumPkpa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KurikulumPkpa>
 */
class KurikulumPkpaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => 'Kurikulum PKPA Propindo',
            'versi' => fake()->unique()->bothify('PKPA-####-????'),
        ];
    }
}
