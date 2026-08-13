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
