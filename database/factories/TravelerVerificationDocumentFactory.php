<?php

namespace Database\Factories;

use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelerVerificationDocument>
 */
class TravelerVerificationDocumentFactory extends Factory
{
    protected $model = TravelerVerificationDocument::class;

    public function definition(): array
    {
        return [
            'traveler_verification_id' => TravelerVerification::factory(),
            'document_type' => TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            'disk' => 'local',
            'storage_path' => 'traveler-documents/test/'.fake()->uuid().'.pdf',
            'original_filename' => 'document.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 102400,
            'uploaded_by' => User::factory(),
        ];
    }

    public function ofType(string $type): static
    {
        return $this->state(fn () => ['document_type' => $type]);
    }
}
