<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // شماره تلفن: مقدار رمزنگاری‌شده برای نمایش + hash برای Unique Check بدون افشای مقدار خام.
            $table->text('phone_encrypted')->nullable()->after('password');
            $table->string('phone_hash')->nullable()->unique()->after('phone_encrypted');

            $table->string('telegram_username')->nullable()->after('phone_hash');
            $table->unsignedBigInteger('telegram_user_id')->nullable()->unique()->after('telegram_username');

            $table->string('locale', 5)->default('fa')->after('telegram_user_id');

            $table->enum('status', ['active', 'suspended', 'banned'])->default('active')->after('locale');
            $table->timestamp('suspended_until')->nullable()->after('status');

            $table->timestamp('last_login_at')->nullable()->after('suspended_until');

            $table->softDeletes();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'phone_encrypted',
                'phone_hash',
                'telegram_username',
                'telegram_user_id',
                'locale',
                'status',
                'suspended_until',
                'last_login_at',
            ]);
        });
    }
};
