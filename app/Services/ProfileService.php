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
 */
class ProfileService
{
    /**
     * $data must already be validated by the caller (same shape as
     * App\Http\Livewire\Profile\EditProfile::rules()):
     * display_name, bio, country_code, city, phone, telegram_username,
     * telegram_user_id, show_phone, show_telegram, contact_preference.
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
                $user->phone = $data['phone'] ?: null;
                $user->telegram_username = $data['telegram_username'] ?: null;
                $user->telegram_user_id = $data['telegram_user_id'] ?: null;
                $user->save();

                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'display_name' => $data['display_name'],
                        'bio' => $data['bio'],
                        'country_code' => $data['country_code'],
                        'city' => $data['city'],
                        'show_phone' => $data['show_phone'],
                        'show_telegram' => $data['show_telegram'],
                        'contact_preference' => $data['contact_preference'],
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
