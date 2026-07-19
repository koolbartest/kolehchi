<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * پایه دامنه آگهی‌ها — Phase 2، کوچک‌ترین برش امن اول (رجوع به گزارش
 * معماری Phase 2). یک جدول مرکزی برای هر سه نوع آگهی (ارسال بار/مسافر/
 * همسفر) به‌جای سه جدول جدا، طبق الزام «یک دیتابیس مرکزی، بدون تکرار
 * قوانین کسب‌وکار بین وب و تلگرام».
 *
 * فیلدهای مشترک/قابل‌فیلتر (نوع، وضعیت، مبدأ/مقصد، تاریخ سفر، قیمت) ستون
 * واقعی‌اند تا جست‌وجو/فیلتر (فاز بعد) بدون Join روی این جدول کار کند.
 * فیلدهای اختصاصی هر نوع (وزن بار، ظرفیت مسافر، ترجیح همسفر و ...) در
 * ستون meta_json نگه داشته می‌شوند — هم‌راستا با الگوی موجود
 * Setting::value_json در همین پروژه — تا این Migration نیازی به تغییر
 * مکرر به‌ازای هر فیلد جدید نداشته باشد. عمداً «attributes» نام‌گذاری
 * نشده تا با پراپرتی داخلی $attributes مدل Eloquent تداخل نکند.
 *
 * وضعیت «Registered Traveler» عمداً در این جدول نیست: طبق تصمیم محصول،
 * این وضعیت باید per-advertisement/per-trip باشد (نه یک Boolean دائمی
 * روی کاربر) و در فاز بعد از طریق یک جدول جداگانه traveler_verifications
 * اضافه می‌شود؛ این Migration هیچ فرضی درباره شکل دقیق آن جدول (اسناد،
 * KYC، بازبینی دستی) نمی‌سازد.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertisements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->enum('type', ['cargo', 'traveler', 'companion']);
            $table->enum('status', ['pending_review', 'published', 'rejected', 'expired'])
                ->default('pending_review');

            $table->string('origin_country', 2)->nullable();
            $table->string('origin_city')->nullable();
            $table->string('destination_country', 2)->nullable();
            $table->string('destination_city')->nullable();
            $table->date('travel_date')->nullable();

            $table->string('title');
            $table->text('description')->nullable();

            $table->decimal('price', 10, 2)->nullable();
            $table->string('currency', 3)->nullable();

            $table->json('meta_json')->nullable();

            $table->unsignedInteger('views_count')->default(0);
            $table->text('rejection_reason')->nullable();

            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // ایندکس‌های ترکیبی توصیه‌شده در گزارش معماری Phase 2 (بخش ۲):
            // فهرست عمومی/جست‌وجو بر اساس نوع+وضعیت+تاریخ انتشار، فیلتر
            // مسیر بر اساس شهر مبدأ/مقصد، و مرتب‌سازی/فیلتر بر اساس تاریخ
            // سفر. ایندکس user_id به‌صورت ضمنی از طریق constrained() ایجاد
            // می‌شود.
            $table->index(['type', 'status', 'published_at']);
            $table->index(['origin_city', 'destination_city']);
            $table->index('travel_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisements');
    }
};
