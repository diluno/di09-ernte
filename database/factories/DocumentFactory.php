<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'title' => $this->faker->sentence(3),
            'body' => "## Ausgangslage\n\n".$this->faker->paragraph(),
            'dated_on' => now()->toDateString(),
        ];
    }
}
