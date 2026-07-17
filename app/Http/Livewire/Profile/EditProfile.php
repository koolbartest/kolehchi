<?php

namespace App\Http\Livewire\Profile;

use App\Rules\UniquePhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * PROF-001 — پروفایل + تنظیمات حریم خصوصی تماس (بخشی از Phase 1).
 * اتصال اختیاری Telegram username/user id اینجا ذخیره می‌شود (فقط ذخیره؛
 * انتشار در Phase 7 است). telegram_user_id در Revision 2 واقعاً به فرم
 * اضافه شد (در Revision 1 فقط در دیتابیس رزرو شده بود اما در UI/API
 * قابل تنظیم نبود — رفع اشکال گزارش‌شده در بازبینی).
 */
class EditProfile extends Component
{
    use WithFileUploads, BlocksDuringMaintenance;

    public string $display_name = '';
    public ?string $bio = null;
    public ?string $country_code = null;
    public ?string $city = null;
    public string $phone = '';
    public ?string $telegram_username = null;
    public ?string $telegram_user_id = null;

    public bool $show_phone = false;
    public bool $show_telegram = true;
    public string $contact_preference = 'telegram';

    public $avatar = null;

    /**
     * MIME/پسوندهای مجاز آواتار — svg و gif عمداً حذف شده‌اند (ریسک XSS/Zip-bomb).
     */
    private const ALLOWED_AVATAR_TYPES = ['jpeg', 'jpg', 'png', 'webp'];

    public function mount(): void
    {
        $user = Auth::user();
        $profile = $user->profile;

        $this->display_name = $profile->display_name ?? $user->name;
        $this->bio = $profile->bio;
        $this->country_code = $profile->country_code;
        $this->city = $profile->city;
        $this->phone = $user->phone ?? '';
        $this->telegram_username = $user->telegram_username;
        $this->telegram_user_id = $user->telegram_user_id ? (string) $user->telegram_user_id : null;
        $this->show_phone = (bool) $profile->show_phone;
        $this->show_telegram = (bool) $profile->show_telegram;
        $this->contact_preference = $profile->contact_preference ?? 'telegram';
    }

    protected function rules(): array
    {
        $userId = Auth::id();

        return [
            'display_name' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32', new UniquePhoneNumber($userId)],
            'telegram_username' => [
                'nullable', 'string', 'max:32', 'regex:/^[a-zA-Z0-9_]{5,32}$/',
                Rule::unique('users', 'telegram_username')->ignore($userId),
            ],
            'telegram_user_id' => [
                'nullable', 'integer', 'digits_between:5,15',
                Rule::unique('users', 'telegram_user_id')->ignore($userId),
            ],
            'show_phone' => ['boolean'],
            'show_telegram' => ['boolean'],
            'contact_preference' => ['required', Rule::in(['telegram', 'phone', 'both'])],
            'avatar' => ['nullable', 'image', 'mimes:'.implode(',', self::ALLOWED_AVATAR_TYPES), 'max:2048'],
        ];
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۱: قبلاً (۱) فایل آواتار قدیمی بلافاصله
     * و قبل از اطمینان از موفقیت ذخیره جدید حذف می‌شد — اگر مرحله بعدی
     * (ذخیره User/Profile در دیتابیس) شکست می‌خورد، هم فایل قدیمی از بین
     * رفته بود و هم چیزی جدید ذخیره نشده بود (از دست‌رفتن داده)؛ و (۲)
     * تغییرات User و Profile در یک Transaction اتمی نبودند. اکنون:
     * - فایل جدید (در صورت وجود) قبل از Transaction آپلود می‌شود (چون
     *   Livewire فایل را از قبل در Temporary Storage دارد؛ این بخش خودش
     *   Transaction دیتابیس نیست).
     * - تغییرات User + Profile در یک DB::transaction() اتمی انجام می‌شوند.
     * - اگر Transaction شکست بخورد، فایل تازه‌آپلودشده (نه فایل قدیمی)
     *   فوراً پاک می‌شود تا هیچ فایل یتیمی روی Storage نماند، سپس Exception
     *   دوباره Throw می‌شود (کاربر پیام خطا می‌بیند، نه یک موفقیت دروغین).
     * - فایل قدیمی فقط **بعد از** موفقیت قطعی Transaction حذف می‌شود.
     */
    public function save(): void
    {
        $validated = $this->validate();

        $user = Auth::user();
        $profile = $user->profile;

        $oldAvatarPath = $profile?->avatar_path;
        $newAvatarPath = null;

        if ($this->avatar) {
            // نام فایل تصادفی (رفتار پیش‌فرض store())، بدون افشای نام اصلی؛
            // فقط storage عمومی برای فایل عمومی (SECURITY_PRIVACY_BASELINE.md بخش 5).
            $newAvatarPath = $this->avatar->store('avatars', 'public');
        }

        try {
            DB::transaction(function () use ($user, $validated, $newAvatarPath, $oldAvatarPath) {
                $user->phone = $validated['phone'] ?: null;
                $user->telegram_username = $validated['telegram_username'] ?: null;
                $user->telegram_user_id = $validated['telegram_user_id'] ?: null;
                $user->save();

                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'display_name' => $validated['display_name'],
                        'bio' => $validated['bio'],
                        'country_code' => $validated['country_code'],
                        'city' => $validated['city'],
                        'show_phone' => $validated['show_phone'],
                        'show_telegram' => $validated['show_telegram'],
                        'contact_preference' => $validated['contact_preference'],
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

        $this->dispatch('profile-saved');
    }

    /**
     * حذف واقعی آواتار از Storage، نه فقط پاک‌کردن مقدار ستون دیتابیس
     * (رفع اشکال گزارش‌شده در بازبینی Revision 1).
     */
    public function removeAvatar(): void
    {
        $user = Auth::user();
        $profile = $user->profile;

        if ($profile?->avatar_path && Storage::disk('public')->exists($profile->avatar_path)) {
            Storage::disk('public')->delete($profile->avatar_path);
        }

        $profile?->update(['avatar_path' => null]);
    }

    public function render()
    {
        return view('livewire.profile.edit-profile')->layout('layouts.app');
    }
}
