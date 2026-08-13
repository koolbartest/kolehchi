<?php

namespace App\Http\Controllers\Api;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    use ApiResponses;

    private const ALLOWED_AVATAR_TYPES = ['jpeg', 'jpg', 'png', 'webp'];

    /**
     * Contact-disclosure redesign: raw telegram_username/telegram_user_id
     * are no longer exposed here — Telegram identity is not part of the
     * normal Profile/account surface, only a connected/not-connected
     * status (same signal already used on the Web side, see
     * App\Http\Livewire\Profile\EditProfile::mount()).
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');

        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'telegram_connected' => filled($user->telegram_user_id),
            'status' => $user->status,
            'email_verified' => $user->hasVerifiedEmail(),
            'profile' => $user->profile,
        ]);
    }

    /**
     * Contact-disclosure redesign: email and phone are registered
     * security/identity fields and are never accepted by this endpoint —
     * 'prohibited' rejects the request with a validation error if a
     * client explicitly submits either (rather than silently accepting or
     * silently dropping them), matching the exact same contract enforced
     * on the Web side by App\Http\Livewire\Profile\EditProfile's
     * #[Locked] phone/email properties. Telegram username/id are likewise
     * no longer editable through normal profile editing — only the
     * separate verified App\Services\Telegram\TelegramLinkService flow
     * may write them.
     *
     * Only the Profile row is written now (no more $user->save()) since
     * nothing on the User model is touched by this endpoint anymore.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['prohibited'],
            'email' => ['prohibited'],
        ]);

        DB::transaction(function () use ($user, $validated) {
            $user->profile()->updateOrCreate(['user_id' => $user->id], [
                'display_name' => $validated['display_name'],
                'bio' => $validated['bio'] ?? null,
                'country_code' => $validated['country_code'] ?? null,
                'city' => $validated['city'] ?? null,
                'address' => $validated['address'] ?? null,
            ]);
        });

        return $this->success($user->fresh('profile'));
    }

    /**
     * Contact-disclosure redesign: show_email replaces show_telegram as
     * the second independent disclosure gate (alongside show_phone);
     * contact_preference is no longer accepted here. show_telegram and
     * contact_preference remain dormant columns on profiles for backward
     * compatibility — this endpoint simply never writes them anymore.
     */
    public function updatePrivacy(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'show_phone' => ['required', 'boolean'],
            'show_email' => ['required', 'boolean'],
        ]);

        $user->profile()->updateOrCreate(
            ['user_id' => $user->id],
            $validated + ['display_name' => $user->profile?->display_name ?? $user->name]
        );

        return $this->success($user->fresh('profile')->profile);
    }

    /**
     * رفع اشکال Revision 4 مورد ۴: قبلاً ترتیب عملیات این بود: (۱) فایل
     * جدید در Storage ذخیره شود، (۲) دیتابیس به‌روزرسانی شود، (۳) فایل
     * قدیمی بلافاصله حذف شود — مستقل از موفقیت مرحله (۲). اگر مرحله (۲)
     * (نوشتن دیتابیس) شکست می‌خورد، فایل تازه‌آپلودشده روی Storage باقی
     * می‌ماند بدون هیچ ارجاعی در دیتابیس (Orphan File) و در برخی مسیرهای
     * خطا فایل قدیمی هم از دست می‌رفت.
     *
     * الگوی اصلاح‌شده (مطابق EditProfile::save() نسخه وب):
     * ۱) فایل جدید ابتدا در Storage ذخیره می‌شود (خارج از Transaction،
     *    چون Storage تراکنش‌پذیر نیست).
     * ۲) به‌روزرسانی دیتابیس (با updateOrCreate تا Profile ناموجود هم
     *    پوشش داده شود) داخل DB::transaction() انجام می‌شود.
     * ۳) اگر Transaction Throw کند، فایل تازه‌آپلودشده فوراً پاک می‌شود
     *    (جلوگیری از Orphan File) و خطا دوباره Throw می‌شود — فایل قدیمی
     *    دست‌نخورده باقی می‌ماند.
     * ۴) فایل قدیمی فقط **بعد از** موفقیت قطعی Transaction، و فقط اگر
     *    واقعاً با یک مسیر متفاوت جایگزین شده باشد، حذف می‌شود.
     */
    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:'.implode(',', self::ALLOWED_AVATAR_TYPES), 'max:2048'],
        ]);

        $user = $request->user();
        $oldAvatarPath = $user->profile?->avatar_path;
        $existingDisplayName = $user->profile?->display_name;

        $newAvatarPath = $request->file('avatar')->store('avatars', 'public');

        try {
            DB::transaction(function () use ($user, $newAvatarPath, $existingDisplayName) {
                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'avatar_path' => $newAvatarPath,
                        'display_name' => $existingDisplayName ?? $user->name,
                    ]
                );
            });
        } catch (\Throwable $e) {
            if (Storage::disk('public')->exists($newAvatarPath)) {
                Storage::disk('public')->delete($newAvatarPath);
            }

            throw $e;
        }

        if ($oldAvatarPath && $oldAvatarPath !== $newAvatarPath
            && Storage::disk('public')->exists($oldAvatarPath)) {
            Storage::disk('public')->delete($oldAvatarPath);
        }

        return $this->success(['avatar_path' => $newAvatarPath]);
    }

    /**
     * رفع اشکال Revision 4 مورد ۴: قبلاً فایل *قبل* از نوشتن دیتابیس حذف
     * می‌شد — اگر نوشتن دیتابیس (پاک‌کردن `avatar_path`) شکست می‌خورد،
     * فایل از بین رفته بود اما ستون دیتابیس همچنان به مسیر (اکنون
     * ناموجود) اشاره می‌کرد. اکنون ترتیب معکوس شده: ابتدا دیتابیس
     * به‌روزرسانی می‌شود (در Transaction)، فایل فقط بعد از موفقیت قطعی آن
     * حذف می‌شود. اگر Transaction شکست بخورد، فایل دست‌نخورده باقی
     * می‌ماند (امن در برابر خطای دیتابیس).
     */
    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $path = $user->profile?->avatar_path;

        if ($path) {
            DB::transaction(function () use ($user) {
                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    ['avatar_path' => null]
                );
            });

            if (Storage::disk('public')->exists($path)) {
                Storage::disk('public')->delete($path);
            }
        }

        return $this->success([], ['message' => 'avatar_removed']);
    }
}
