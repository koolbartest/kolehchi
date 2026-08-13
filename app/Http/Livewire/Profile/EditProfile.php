<?php

namespace App\Http\Livewire\Profile;

use App\Services\ProfileService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * PROF-001 — پروفایل + تنظیمات حریم خصوصی تماس.
 *
 * Contact-disclosure redesign: email و phone فیلدهای امنیتی/هویتی حساب
 * هستند، نه اطلاعات پروفایل قابل‌ویرایش — با #[Locked] Livewire علامت‌گذاری
 * شده‌اند تا حتی یک درخواست دست‌کاری‌شدهٔ مستقیم به Component (نه فقط UI)
 * هم نتواند مقدارشان را تغییر دهد؛ Livewire خودش با
 * CannotUpdateLockedPropertyException این تلاش را رد می‌کند. تغییر واقعی
 * این دو مقدار نیازمند یک جریان امن/تأییدشدهٔ جداگانه است که هنوز ساخته
 * نشده (عمداً خارج از این Phase).
 *
 * Telegram username/user id دیگر در این فرم قابل‌مشاهده/ویرایش نیستند —
 * فقط یک وضعیت فشرده «متصل/غیرمتصل» نمایش داده می‌شود (رجوع به Blade).
 * خودِ ستون‌ها و مسیر واقعی اتصال (App\Services\Telegram\TelegramLinkService،
 * از طریق profile.telegram) کاملاً دست‌نخورده باقی مانده‌اند.
 */
class EditProfile extends Component
{
    use WithFileUploads, BlocksDuringMaintenance;

    public string $display_name = '';
    public ?string $bio = null;
    public ?string $country_code = null;
    public ?string $city = null;
    public ?string $address = null;

    #[Locked]
    public string $phone = '';

    #[Locked]
    public string $email = '';

    public bool $telegramConnected = false;

    public bool $show_phone = false;
    public bool $show_email = false;

    public $avatar = null;

    /**
     * MIME/پسوندهای مجاز آواتار — svg و gif عمداً حذف شده‌اند (ریسک XSS/Zip-bomb).
     */
    private const ALLOWED_AVATAR_TYPES = ['jpeg', 'jpg', 'png', 'webp'];

    /**
     * $user->profile می‌تواند null باشد (مثلاً کاربری که از طریق
     * koolbar:seed-owner ساخته شده، نه جریان عادی Register که همیشه یک
     * ردیف Profile هم‌زمان می‌سازد). قبلاً این متد فرض می‌کرد $profile
     * همیشه وجود دارد و مستقیماً $profile->field می‌خواند — برای چنین
     * کاربری با خطای Fatal «Attempt to read property on null» شکست
     * می‌خورد. اکنون همه‌جا از ?-> استفاده شده، با همان مقادیر پیش‌فرضی که
     * ستون‌های جدول profiles در Migration دارند (show_phone=false،
     * show_email=false) تا رفتار برای یک کاربر بدون Profile دقیقاً همان
     * چیزی باشد که بعد از اولین Save او در دیتابیس ذخیره می‌شد.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $profile = $user->profile;

        $this->display_name = $profile?->display_name ?? $user->name;
        $this->bio = $profile?->bio;
        $this->country_code = $profile?->country_code;
        $this->city = $profile?->city;
        $this->address = $profile?->address;
        $this->phone = $user->phone ?? '';
        $this->email = $user->email;
        $this->telegramConnected = filled($user->telegram_user_id);
        $this->show_phone = (bool) ($profile?->show_phone ?? false);
        $this->show_email = (bool) ($profile?->show_email ?? false);
    }

    protected function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:500'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:500'],
            'show_phone' => ['boolean'],
            'show_email' => ['boolean'],
            'avatar' => ['nullable', 'image', 'mimes:'.implode(',', self::ALLOWED_AVATAR_TYPES), 'max:2048'],
        ];
    }

    /**
     * Write path moved to App\Services\ProfileService::updateProfile() —
     * same validated data, same avatar-upload/replace/rollback behavior,
     * same atomic User+Profile transaction (see that class's docblock for
     * the full rationale). This method stays thin so Web, Telegram, and
     * the future API can all call the same service instead of duplicating
     * this logic.
     */
    public function save(): void
    {
        $validated = $this->validate();

        app(ProfileService::class)->updateProfile(Auth::user(), $validated, $this->avatar);

        $this->dispatch('profile-saved');
    }

    /**
     * Write path moved to App\Services\ProfileService::removeAvatar().
     */
    public function removeAvatar(): void
    {
        app(ProfileService::class)->removeAvatar(Auth::user());
    }

    public function render()
    {
        return view('livewire.profile.edit-profile')->layout('layouts.app');
    }
}
