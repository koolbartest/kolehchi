<?php

namespace App\Http\Livewire\Profile;

use App\Rules\UniquePhoneNumber;
use App\Services\ProfileService;
use Illuminate\Support\Facades\Auth;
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
