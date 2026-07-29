<?php

namespace App\Models;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Phase 15B-A — domain foundation only. The sole write path is
 * App\Services\ReportService::submit() (creation, always `open`) — no
 * resolve()/dismiss() transition exists yet (Phase 15B-C). No Controller/
 * Livewire/API/Telegram surface exists yet for this model.
 *
 * `reportable` is polymorphic (`reportable_type`/`reportable_id`) across the
 * three approved targets — User, Advertisement, Interaction — resolved via
 * the explicit morph map registered in App\Providers\AppServiceProvider
 * (short aliases stored in the DB, never a raw class name).
 *
 * No phone, Telegram username, released contact detail, or identity
 * document is ever a column or attribute on this model — `explanation` is
 * free text the reporter supplies about the reported behavior, not contact
 * information.
 */
class Report extends Model
{
    /** @use HasFactory<\Database\Factories\ReportFactory> */
    use HasFactory;

    protected $fillable = [
        'reporter_id',
        'reportable_type',
        'reportable_id',
        'category',
        'explanation',
        'status',
        'resolved_by',
        'resolved_at',
        'resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'category' => ReportCategory::class,
            'status' => ReportStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isOpen(): bool
    {
        return $this->status === ReportStatus::Open;
    }

    public function isUnderReview(): bool
    {
        return $this->status === ReportStatus::UnderReview;
    }

    public function isResolved(): bool
    {
        return $this->status === ReportStatus::Resolved;
    }

    public function isDismissed(): bool
    {
        return $this->status === ReportStatus::Dismissed;
    }
}
