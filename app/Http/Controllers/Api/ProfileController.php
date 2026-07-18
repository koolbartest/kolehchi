<?php

namespace App\Http\Controllers\Api;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Rules\UniquePhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    use ApiResponses;

    private const ALLOWED_AVATAR_TYPES = ['jpeg', 'jpg', 'png', 'webp'];

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');

        return $this->success([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'telegram_username' => $user->telegram_username,
            'telegram_user_id' => $user->telegram_user_id,
            'status' => $user->status,
            'email_verified' => $user->hasVerifiedEmail(),
            'profile' => $user->profile,
        ]);
    }

    /**
     * رفع اشکال Revision 4 مورد ۴: قبلاً `$user->save()` و
     * `$user->profile()->updateOrCreate()` دو نوشتن جدا و غیر-اتمی روی
     * دیتابیس بودند — اگر نوشتن دوم شکست می‌خورد، تغییرات User (مثلاً
     * Phone/Telegram) بدون Rollback ذخیره‌شده باقی می‌ماند در حالی که
     * Profile به‌روزرسانی نشده بود (وضعیت ناهم‌خوان). اکنون هر دو نوشتن
     * داخل یک DB::transaction() اتمی هستند: یا هر دو ذخیره می‌شوند یا
     * هیچ‌کدام. الگوی معادل نسخه وب: App\Http\Livewire\Profile\EditProfile::save().
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', new UniquePhoneNumber($user->id)],
            'telegram_username' => [
                'nullable', 'string', 'max:32', 'regex:/^[a-zA-Z0-9_]{5,32}$/',
                Rule::unique('users', 'telegram_username')->ignore($user->id),
            ],
            'telegram_user_id' => [
                'nullable', 'integer', 'digits_between:5,15',
                Rule::unique('users', 'telegram_user_id')->ignore($user->id),
            ],
        ]);

        DB::transaction(function () use ($user, $validated) {
            $user->phone = $validated['phone'] ?? null;
            $user->telegram_username = $validated['telegram_username'] ?? null;
            $user->telegram_user_id = $validated['telegram_user_id'] ?? null;
            $user->save();

            $user->profile()->updateOrCreate(['user_id' => $user->id], [
                'display_name' => $validated['display_name'],
                'bio' => $validated['bio'] ?? null,
                'country_code' => $validated['country_code'] ?? null,
                'city' => $validated['city'] ?? null,
            ]);
        });

        return $this->success($user->fresh('profile'));
    }

    public function updatePrivacy(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'show_phone' => ['required', 'boolean'],
            'show_telegram' => ['required', 'boolean'],
            'contact_preference' => ['required', Rule::in(['telegram', 'phone', 'both'])],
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
