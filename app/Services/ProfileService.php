<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * PROF-001 — sole write path for profile updates (moved out of
 * App\Http\Livewire\Profile\EditProfile, zero behavior change). Typed
 * against the framework's own Illuminate\Http\UploadedFile rather than
 * Livewire's TemporaryUploadedFile (which extends it) so this is callable
 * from Web, Telegram, and the future API without a Livewire dependency.
 *
 * Contact-disclosure redesign: email and phone are registered
 * security/identity fields and are never accepted here — this method has
 * no $user->email/$user->phone write path at all, on purpose, so there is
 * no accidental way for a future caller to reintroduce one. Telegram
 * username/id are likewise no longer editable through normal profile
 * editing (still written only by the separate verified
 * App\Services\Telegram\TelegramLinkService flow). show_telegram and
 * contact_preference are intentionally never written here anymore — they
 * remain dormant, unused columns kept only for backward compatibility.
 */
class ProfileService
{
    /**
     * $data must already be validated by the caller (same shape as
     * App\Http\Livewire\Profile\EditProfile::rules()):
     * display_name, bio, country_code, city, address, show_phone,
     * show_email. address is private account/profile information — never
     * read by App\Services\ContactRequestService::releasedContact() or
     * exposed to other users.
     */
    public function updateProfile(User $user, array $data, ?UploadedFile $avatar = null): void
    {
        $profile = $user->profile;

        $oldAvatarPath = $profile?->avatar_path;
        $newAvatarPath = null;

        if ($avatar) {
            // نام فایل تصادفی (رفتار پیش‌فرض store())، بدون افشای نام اصلی؛
            // فقط storage عمومی برای فایل عمومی (SECURITY_PRIVACY_BASELINE.md بخش 5).
            $newAvatarPath = $avatar->store('avatars', 'public');
        }

        try {
            DB::transaction(function () use ($user, $data, $newAvatarPath, $oldAvatarPath) {
                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'display_name' => $data['display_name'],
                        'bio' => $data['bio'],
                        'country_code' => $data['country_code'],
                        'city' => $data['city'],
                        'address' => $data['address'],
                        'show_phone' => $data['show_phone'],
                        'show_email' => $data['show_email'],
                        'avatar_path' => $newAvatarPath ?? $oldAvatarPath,
                    ]
                );
            });
        } catch (\Throwable $e) {
            if ($newAvatarPath && Storage::disk('public')->exists($newAvatarPath)) {
                Storage::disk('public')->delete($newAvatarPath);
            }

            throw $e;
        }

        // حذف فایل قدیمی فقط بعد از موفقیت قطعی Transaction، و فقط اگر
        // واقعاً جایگزین شده باشد.
        if ($newAvatarPath && $oldAvatarPath && $oldAvatarPath !== $newAvatarPath
            && Storage::disk('public')->exists($oldAvatarPath)) {
            Storage::disk('public')->delete($oldAvatarPath);
        }
    }

    /**
     * Kolehchi registration redesign Slice 3 — sole write path for the
     * post-verification profile-completion step. Unlike updateProfile()
     * above, this is the one place phone IS written after registration
     * (first-time only, from App\Http\Livewire\Profile\CompleteProfile,
     * never from the locked EditProfile form) — country_code is required
     * alongside it so the two fields User::hasCompletedProfile() checks
     * are always written together, atomically, in one transaction.
     *
     * $data must already be validated by the caller: phone, country_code,
     * and optionally name/city/address. display_name falls back to the
     * user's username (never null, unlike name) since profiles.display_name
     * is NOT NULL at the schema level and name is optional here — this
     * avoids a migration to relax that constraint.
     */
    public function completeProfile(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            if (filled($data['name'] ?? null)) {
                $user->name = $data['name'];
            }
            $user->phone = $data['phone'];
            $user->save();

            // Livewire's public string properties default to '' rather than
            // null, so a blank optional field arrives here as '' — `??`
            // would treat that as "present" and skip the fallback. `filled()`
            // is required for name/city/address to actually behave as
            // optional (empty input -> null column / username fallback).
            $user->profile()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'display_name' => filled($data['name'] ?? null)
                        ? $data['name']
                        : ($user->profile?->display_name ?? $user->username),
                    'country_code' => $data['country_code'],
                    'city' => filled($data['city'] ?? null) ? $data['city'] : null,
                    'address' => filled($data['address'] ?? null) ? $data['address'] : null,
                ]
            );
        });
    }

    /**
     * حذف واقعی آواتار از Storage، نه فقط پاک‌کردن مقدار ستون دیتابیس.
     */
    public function removeAvatar(User $user): void
    {
        $profile = $user->profile;

        if ($profile?->avatar_path && Storage::disk('public')->exists($profile->avatar_path)) {
            Storage::disk('public')->delete($profile->avatar_path);
        }

        $profile?->update(['avatar_path' => null]);
    }
}
