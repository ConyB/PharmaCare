<?php

namespace Database\Factories;

use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test prescription items only: 2 units of a new Active medicine of the prescription's organization, with no dosage,
 * duration or notes.
 *
 * @extends Factory<PrescriptionItem>
 */
class PrescriptionItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'prescription_id' => Prescription::factory(),
            'medicine_id' => fn (array $attributes) => Medicine::factory()->create([
                'organization_id' => Prescription::query()->whereKey($attributes['prescription_id'])->value('organization_id'),
            ])->id,
            'quantity' => 2,
            'dosage_instructions' => null,
            'duration' => null,
            'notes' => null,
        ];
    }
}
