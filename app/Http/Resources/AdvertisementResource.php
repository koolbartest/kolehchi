<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Phase 2 Slice 3 — قالب یکنواخت و پایدار برای هر مصرف‌کننده‌ای که یک
 * Advertisement عمومی می‌بیند (API عمومی، و در آینده وب/تلگرام). Whitelist
 * صریح است (نه ‌$advertisement->toArray() با یک except())، دقیقاً چون
 * الزام صریح این Slice می‌گوید هرگز نباید afشا شود: user_id خام،
 * rejection_reason/approved_by/approved_at (فیلدهای داخلی بازبینی)، یا هر
 * فیلد کاربر به‌جز id/name (بدون email/phone — که در مدل User با $hidden
 * پنهان‌اند، اما این Whitelist مستقل هم محافظت می‌کند تا حتی اگر فردا
 * $hidden آن مدل تغییر کرد، این Resource باز هم چیزی بیش از id/name
 * برنگرداند).
 *
 * origin/destination به‌صورت Object تودرتو (نه فیلد تخت) طبق الزام
 * چندکشوری از ابتدا — این شکل بدون تغییر برای هر کشور جدید (مثلاً
 * استرالیا) کار می‌کند.
 */
class AdvertisementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'origin' => [
                'country' => $this->origin_country,
                'city' => $this->origin_city,
            ],
            'destination' => [
                'country' => $this->destination_country,
                'city' => $this->destination_city,
            ],
            'travel_date' => $this->travel_date?->toDateString(),
            'title' => $this->title,
            'description' => $this->description,
            'price' => $this->price,
            'currency' => $this->currency,
            'meta' => $this->meta_json ?? [],
            'views_count' => $this->views_count,
            'published_at' => $this->published_at?->toJSON(),
            'expires_at' => $this->expires_at?->toJSON(),
            'created_at' => $this->created_at?->toJSON(),
            'owner' => [
                'id' => $this->user?->id,
                'name' => $this->user?->name,
            ],
        ];
    }
}
