<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    /** @use HasFactory<\Database\Factories\ProfileFactory> */
    use HasFactory;

    public const CONTACT_TELEGRAM = 'telegram';
    public const CONTACT_PHONE = 'phone';
    public const CONTACT_BOTH = 'both';

    protected $fillable = [
        'user_id',
        'display_name',
        'avatar_path',
        'bio',
        'country_code',
        'city',
        'address',
        'show_phone',
        'show_telegram',
        'show_email',
        'contact_preference',
    ];

    protected function casts(): array
    {
        return [
            'show_phone' => 'boolean',
            'show_telegram' => 'boolean',
            'show_email' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
