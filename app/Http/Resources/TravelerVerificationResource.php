<?php

namespace App\Http\Resources;

use App\Models\TravelerVerification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 2 Slice 10B-1 — explicit whitelist for every consumer of a
 * TravelerVerification (owner or staff — never public, see
 * TravelerVerificationPolicy). `contact_phone` is the one private/staff-only
 * field (product decision, mirrors the model's own $hidden docblock): it is
 * only included via $this->when() when the requesting actor passes the same
 * `viewAnyStatus` ability TravelerVerificationQueryService uses to decide
 * full vs owned-only access, i.e. only for staff, never for the owner
 * viewing their own record. No passport/ID/ticket/document/payment/file-path
 * field exists on this model at all; this whitelist keeps it that way for
 * any future column addition too.
 */
class TravelerVerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $actor = $request->user();
        $isStaff = $actor && Gate::forUser($actor)->allows('viewAnyStatus', TravelerVerification::class);

        return [
            'id' => $this->id,
            'status' => $this->status,
            'origin' => [
                'country' => $this->origin_country,
                'city' => $this->origin_city,
            ],
            'destination' => [
                'country' => $this->destination_country,
                'city' => $this->destination_city,
            ],
            'flight_date' => $this->flight_date?->toDateString(),
            'notes' => $this->notes,
            'rejection_reason' => $this->rejection_reason,
            'advertisement_id' => $this->advertisement_id,
            'reviewed_at' => $this->reviewed_at?->toJSON(),
            'created_at' => $this->created_at?->toJSON(),
            'owner' => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ],
            'contact_phone' => $this->when($isStaff, $this->contact_phone),
        ];
    }
}
