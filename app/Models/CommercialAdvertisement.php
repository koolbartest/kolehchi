<?php

namespace App\Models;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Enums\CommercialAdvertisementType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Phase 18A — Commercial Advertisement (sponsor text/banner placement)
 * domain foundation only. No Service/Policy/Controller/Livewire/route
 * exists yet on this model — those are Phase 18B onward (see the Phase 18
 * plan's implementation order). Distinct from App\Models\Advertisement
 * (cargo/traveler/companion listings); the two domains share no table,
 * relation, or business rule.
 *
 * Deliberately does not include any query scope (e.g. "currently eligible
 * for placement X") or expiration-check method (e.g. isDueForExpiration())
 * at this Phase — mirrors App\Models\Review's identical Phase 15C-A
 * foundation-only precedent (isVisible()/isHidden() only, no scopes; its
 * query-side logic arrived later alongside the service that owns it). Here,
 * that logic belongs to the not-yet-built
 * App\Services\CommercialAdvertisementQueryService (Phase 18B), which will
 * be the single place "eligible to display" is ever decided — adding it to
 * the model now would pre-empt that Service and risk a second, divergent
 * definition later.
 */
class CommercialAdvertisement extends Model
{
    /** @use HasFactory<\Database\Factories\CommercialAdvertisementFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'type',
        'placement',
        'title',
        'body',
        'image_path',
        'link_url',
        'starts_at',
        'ends_at',
        'rotation_weight',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => CommercialAdvertisementType::class,
            'placement' => CommercialAdvertisementPlacement::class,
            'status' => CommercialAdvertisementStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'rotation_weight' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isActive(): bool
    {
        return $this->status === CommercialAdvertisementStatus::Active;
    }

    public function isPaused(): bool
    {
        return $this->status === CommercialAdvertisementStatus::Paused;
    }

    public function isExpired(): bool
    {
        return $this->status === CommercialAdvertisementStatus::Expired;
    }
}
