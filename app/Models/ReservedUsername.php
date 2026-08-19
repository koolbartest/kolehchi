<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Admin-manageable reserved/blocked username list (see
 * App\Rules\NotReservedUsername). `normalized_value` is the canonical form
 * produced by App\Support\UsernameNormalizer — always write through that
 * normalizer, never insert a raw value directly, or lookups will silently
 * miss variants.
 */
class ReservedUsername extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'normalized_value',
        'label',
        'reason',
        'created_by',
    ];
}
