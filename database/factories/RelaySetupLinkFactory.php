<?php

namespace Database\Factories;

use App\Models\Printer;
use App\Models\RelaySetupLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RelaySetupLink>
 */
class RelaySetupLinkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'printer_id' => Printer::query()->firstOrFail()->getKey(),
            'code_hash' => RelaySetupLink::hashCode(Str::random(40)),
            'expires_at' => now()->addMinutes(RelaySetupLink::LIFETIME_MINUTES),
        ];
    }
}
