<?php

namespace App\Console\Commands;

use App\Models\Profile;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * ساخت امن Owner اولیه. طبق دستور صریح سند منبع:
 * «Seed کردن Owner اولیه از Environment Variable یا command امن، نه اطلاعات
 * Hard-coded». ایمیل/نام از OWNER_EMAIL و OWNER_NAME در .env خوانده می‌شود؛
 * رمز عبور هرگز در .env ذخیره نمی‌شود — همیشه به‌صورت تعاملی و پنهان
 * (secret prompt) از اجراکننده دستور پرسیده می‌شود.
 *
 * Revision 2 — دو رفع اشکال گزارش‌شده در بازبینی مستقل:
 * ۱) `email_verified_at` و `status` قبلاً از طریق Mass Assignment
 *    (`updateOrCreate`) تنظیم می‌شدند، اما این ستون‌ها عمداً در $fillable
 *    مدل User نیستند (کنترل امنیتی) پس هرگز واقعاً ذخیره نمی‌شدند. اکنون
 *    این فیلدهای حساس با forceFill() صریح و کنترل‌شده تنظیم می‌شوند.
 * ۲) تضمین «فقط یک Owner مجاز است»: اگر با --force owner جدیدی (با ایمیل
 *    متفاوت) ساخته شود، نقش owner از تمام کاربران دیگر که قبلاً این نقش
 *    را داشتند صریحاً حذف می‌شود تا هرگز بیش از یک Owner هم‌زمان وجود
 *    نداشته باشد. انتقال مالکیت کامل (Transfer) در Phase 1 پیاده‌سازی
 *    نمی‌شود؛ این فقط یک قفل ایمنی برای جلوگیری از حالت چند-Owner است.
 *
 * Revision 3 مورد ۱۳ — رفع اشکال: ساخت/بازنویسی/انتقال Owner قبلاً هرگز
 * در Audit Log ثبت نمی‌شد (حساس‌ترین عملیات کل سیستم، بدون هیچ رد‌پایی).
 * اکنون هر سه حالت (ساخت Owner جدید، بازنویسی رمز عبور Owner موجود، و
 * حذف نقش owner از Ownerهای قبلی هنگام --force) صریحاً از طریق همان
 * App\Services\AuditLogService مرکزی ثبت می‌شوند. چون این یک دستور CLI
 * است (نه یک HTTP Request با کاربر Session-دار)، «actor» در این رکوردها
 * `null` است و به‌جای آن در خود Payload به‌صراحت قید می‌شود که منشأ این
 * تغییر خط‌فرمان (`koolbar:seed-owner`) بوده — نه یک اقدام ناشناس.
 */
class SeedOwnerCommand extends Command
{
    protected $signature = 'koolbar:seed-owner {--force : بازنویسی Owner موجود در صورت نیاز}';

    protected $description = 'ساخت امن حساب Owner اولیه از Environment Variable + رمز عبور تعاملی';

    public function handle(): int
    {
        $email = config('koolbar.owner_email');
        $name = config('koolbar.owner_name');

        if (! $email || ! $name) {
            $this->error('OWNER_EMAIL و OWNER_NAME باید در .env تنظیم شده باشند.');

            return self::FAILURE;
        }

        $existingOwners = User::role('owner')->get();
        $existingOwner = $existingOwners->firstWhere('email', $email);
        $otherOwners = $existingOwners->where('email', '!=', $email);

        if ($existingOwners->isNotEmpty() && ! $existingOwner && ! $this->option('force')) {
            $names = $existingOwners->pluck('email')->implode(', ');
            $this->warn("یک Owner دیگر از قبل وجود دارد ({$names}). برای جایگزینی از --force استفاده کنید.");

            return self::FAILURE;
        }

        if ($existingOwner && ! $this->option('force')) {
            $this->warn("Owner با این ایمیل از قبل وجود دارد ({$existingOwner->email}). برای بازنویسی رمز عبور از --force استفاده کنید.");

            return self::FAILURE;
        }

        $password = $this->secret('رمز عبور Owner را وارد کنید (حداقل ۱۰ کاراکتر، حروف بزرگ/کوچک و عدد):');
        $confirm = $this->secret('رمز عبور را دوباره وارد کنید:');

        if ($password !== $confirm) {
            $this->error('رمزهای واردشده مطابقت ندارند.');

            return self::FAILURE;
        }

        try {
            validator(['password' => $password], [
                'password' => ['required', \App\Support\PasswordPolicy::rules()],
            ])->validate();
        } catch (ValidationException $e) {
            $this->error(implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        }

        $wasNewOwner = ! $existingOwner;

        DB::transaction(function () use ($email, $name, $password, $otherOwners, $wasNewOwner) {
            $owner = User::firstOrNew(['email' => $email]);
            $owner->name = $name;
            $owner->password = Hash::make($password);
            $owner->save();

            // فیلدهای حساس (عمداً خارج از $fillable) با forceFill صریح تنظیم می‌شوند —
            // نه از طریق Mass Assignment عمومی.
            $owner->forceFill([
                'email_verified_at' => now(),
                'status' => User::STATUS_ACTIVE,
                'suspended_until' => null,
            ])->save();

            $owner->syncRoles(['owner']);

            Profile::firstOrCreate(
                ['user_id' => $owner->id],
                ['display_name' => $name]
            );

            $auditLog = app(AuditLogService::class);

            $auditLog->log(
                actor: null,
                action: $wasNewOwner ? 'owner.create' : 'owner.password_reset',
                subjectType: User::class,
                subjectId: $owner->id,
                before: null,
                after: [
                    'email' => $owner->email,
                    'source' => 'cli:koolbar:seed-owner',
                    'other_owners_demoted' => $otherOwners->pluck('email')->values()->all(),
                ],
                request: null,
            );

            // تضمین تک‌بودن Owner: نقش owner از هر Owner قبلی دیگر حذف می‌شود
            // (فقط وقتی --force صریح داده شده و ایمیل هدف تغییر کرده است).
            foreach ($otherOwners as $previousOwner) {
                $previousOwner->removeRole('owner');
                $previousOwner->assignRole('user');

                $auditLog->log(
                    actor: null,
                    action: 'owner.transfer_out',
                    subjectType: User::class,
                    subjectId: $previousOwner->id,
                    before: ['roles' => ['owner']],
                    after: [
                        'roles' => ['user'],
                        'source' => 'cli:koolbar:seed-owner',
                        'reason' => 'replaced_by',
                        'new_owner_email' => $email,
                    ],
                    request: null,
                );
            }
        });

        if ($otherOwners->isNotEmpty()) {
            $this->warn('نقش Owner از این کاربران قبلی حذف و به user تغییر یافت: '.$otherOwners->pluck('email')->implode(', '));
        }

        $this->info("Owner با موفقیت ساخته/به‌روزرسانی شد: {$email}");

        return self::SUCCESS;
    }
}
