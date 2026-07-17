# TEST PLAN — Phase 1 (Revision 2)

**هیچ‌کدام از ۷۵ تست زیر در این نشست اجرا نشده‌اند. وضعیت همه: `Not Executed`.**
این سند فقط فهرست دقیق تست‌های نوشته‌شده و دستورهایی است که باید بعداً روی
محیط واقعی (PHP 8.3 + Composer + Node.js + Database) اجرا شوند. تعداد از
۳۴ در Revision 1 به ۷۵ در Revision 2 افزایش یافت (رجوع به `REVIEW_FIXES.md`).

## دستورهای لازم برای اجرای واقعی (به ترتیب)

### ۰. ادغام Application Layer با اسکلت رسمی Laravel 13
```bash
composer create-project laravel/laravel:^13.0 koolbarvancouver-app
cd koolbarvancouver-app
# سپس فایل‌های این تحویل (app/, database/, resources/, routes/, bootstrap/app.php,
# bootstrap/providers.php, config/koolbar.php, config/permission.php, composer.json,
# package.json, vite.config.js, phpunit.xml, .env.example, public/manifest.json,
# public/sw.js, public/icons/) را جایگزین/ادغام کنید — رجوع به INSTALL_LOCAL.md.
```

### ۱. نصب Dependencyها
```bash
composer install
npm install
```

### ۲. ساخت APP_KEY
```bash
cp .env.example .env
php artisan key:generate
```

### ۳. نصب Sanctum (اجباری، قبل از Migration)
```bash
php artisan install:api
```
این دستور جدول `personal_access_tokens` را از خروجی واقعی پکیج
`laravel/sanctum` منتشر می‌کند (نه از یک Migration دستی در این تحویل —
رجوع به `REVIEW_FIXES_R3.md` مورد ۱). **بدون این مرحله، مرحله بعد
(Migration) جدول Token را نمی‌سازد و صدور Token در Login/Register با خطا
مواجه می‌شود.**

### ۴. Migration
```bash
php artisan migrate
```

### ۵. تأیید وجود جدول Sanctum
```bash
php artisan tinker --execute="var_dump(Schema::hasTable('personal_access_tokens'));"
```
باید `bool(true)` چاپ شود. اگر `false` بود، مرحله ۳ (`install:api`) اجرا
نشده یا پیش از Migration نبوده است — رجوع به بخش «Sanctum» پایین همین سند.

### ۶. Seeder
```bash
php artisan db:seed
php artisan koolbar:seed-owner
```

### ۷. Build فایل‌های Frontend
```bash
npm run build
```

### ۸. اجرای تمام Testها
```bash
php artisan test
# یا مستقیم با PHPUnit:
vendor/bin/phpunit
```

خروجی واقعی این دستور (تعداد Pass/Fail، پیام خطاهای احتمالی) باید عیناً در
گزارش تحویل بعدی درج شود — نه خلاصه‌سازی‌شده و نه فرضی.

**نکته مهم برای Test Runner:** چند تست (`SettingsAccessTest`,
`AuditLogTest::test_audit_log_never_stores_raw_password_field`) مستقیماً
`session(['auth.password_confirmed_at' => time()])` را قبل از فراخوانی
Action حساس تنظیم می‌کنند تا نیاز Re-authentication (Password Confirmation)
را شبیه‌سازی کنند؛ این بخشی از طراحی عمدی تست است، نه دور زدن آن.

### ۹. بررسی Routeها
```bash
php artisan route:list
php artisan route:cache   # باید بدون خطای تداخل نام route اجرا شود (رفع اشکال Revision 1)
```

### ۱۰. بررسی PWA
- باز کردن `/manifest.json` در مرورگر و بررسی صحت JSON و بارگذاری آیکون‌ها
- بررسی ثبت Service Worker (`/sw.js`) در DevTools → Application → Service Workers
- تست آفلاین: قطع شبکه در DevTools و بررسی بازگشت به `/offline` (فقط برای صفحات عمومی)
- بررسی این‌که `/admin`, `/profile`, `/login` توسط Service Worker Cache نمی‌شوند (DevTools → Application → Cache Storage)

### ۱۱. بررسی Permissionها و Admin Access
- ورود با کاربر نقش `user` و تلاش برای باز کردن `/admin` → باید 403 بگیرد
- ورود با Owner (ساخته‌شده با `koolbar:seed-owner`) و بررسی دسترسی کامل به `/admin`
- تست تغییر Role از پنل `/admin/users` → باید ابتدا به `/confirm-password` هدایت شود
- تست Ban دائم → باید ابتدا Password Confirmation بخواهد
- تست کاربر Staff که Suspend/Ban شده → نباید به `/admin` دسترسی داشته باشد
- بررسی `Setting::set()` روی کلید خارج از Whitelist (`registration_fee_cad`) از API → باید 404 بگیرد
- **(Revision 3)** ورود با هر کاربری و تلاش برای Ban/Suspend/Reactivate/تغییر Role روی **خودش** → باید همیشه 403 بگیرد، حتی برای Owner (رجوع به بخش «Self-action» پایین)
- **(Revision 3)** فعال‌سازی `maintenance_mode` و بررسی این‌که کاربر عادی صفحه Maintenance می‌بیند اما Owner/Super Admin همچنان به `/admin` دسترسی دارند (رجوع به بخش «Maintenance Mode» پایین)

### ۱۲. بررسی Sanctum (Revision 3 — جدید)
- تأیید این‌که `php artisan install:api` **قبل از** `php artisan migrate` اجرا شده (رجوع به بخش ۳ بالا)
- `Schema::hasTable('personal_access_tokens')` باید `true` برگرداند
- اجرای `tests/Feature/Api/AuthApiTest.php` باید شامل موفقیت این موارد باشد:
  - `test_personal_access_tokens_table_exists`
  - `test_successful_login_creates_a_real_personal_access_token_record` (صدور واقعی Token و ثبت رکورد در جدول)
  - `test_logout_revokes_the_current_access_token` (حذف واقعی رکورد Token هنگام Logout)
- بررسی دستی مکمل (اختیاری): بعد از Login از طریق API، مستقیماً در دیتابیس `SELECT * FROM personal_access_tokens;` را اجرا کنید و مطمئن شوید ستون `tokenable_id` به کاربر صحیح اشاره دارد.

### ۱۳. بررسی Lint/Style (اختیاری ولی توصیه‌شده)
```bash
vendor/bin/pint --test
```

## فهرست تست‌های نوشته‌شده (وضعیت: Not Executed)

### `tests/Feature/Admin/AdminAccessTest.php`

| تست | وضعیت |
|---|---|
| test_regular_user_cannot_access_admin_dashboard | Not Executed |
| test_regular_user_cannot_access_admin_users_page | Not Executed |
| test_guest_is_redirected_from_admin_dashboard | Not Executed |
| test_moderator_can_access_admin_dashboard | Not Executed |
| test_admin_can_access_admin_dashboard | Not Executed |
| test_suspended_staff_cannot_access_admin_panel | Not Executed |
| test_banned_staff_cannot_access_admin_panel | Not Executed |

### `tests/Feature/Admin/AuditLogTest.php`

| تست | وضعیت |
|---|---|
| test_suspending_user_creates_audit_log_entry | Not Executed |
| test_audit_log_never_stores_raw_password_field (اصلاح‌شده Revision 3 — رفع تناقض با Policy) | Not Executed |
| test_admin_without_ban_users_permission_cannot_ban (Revision 3) | Not Executed |
| test_audit_records_cannot_be_updated_or_deleted | Not Executed |
| test_audit_records_cannot_be_deleted | Not Executed |
| test_redaction_is_recursive_for_nested_sensitive_keys | Not Executed |

### `tests/Feature/Admin/RolePermissionTest.php`

| تست | وضعیت |
|---|---|
| test_admin_cannot_promote_user_to_super_admin | Not Executed |
| test_admin_can_promote_user_to_moderator | Not Executed |
| test_super_admin_cannot_demote_or_alter_owner | Not Executed |
| test_owner_can_assign_any_non_owner_role | Not Executed |
| test_owner_cannot_be_assigned_through_normal_role_action | Not Executed |
| test_role_hierarchy_rank_order_is_consistent | Not Executed |
| test_admin_cannot_suspend_or_ban_higher_ranked_staff | Not Executed |
| test_moderator_cannot_act_on_equal_or_higher_rank_staff | Not Executed |
| test_admin_can_suspend_lower_ranked_moderator | Not Executed |

### `tests/Feature/Admin/SettingsAccessTest.php`

| تست | وضعیت |
|---|---|
| test_moderator_cannot_view_settings_page | Not Executed |
| test_admin_can_update_general_setting_key | Not Executed |
| test_admin_cannot_change_sensitive_maintenance_mode_key | Not Executed |
| test_super_admin_can_change_sensitive_maintenance_mode_key_with_password_confirmation | Not Executed |
| test_api_rejects_non_whitelisted_setting_key | Not Executed |

### `tests/Feature/Admin/MobileResponsiveUiTest.php` (Revision 3 — جدید، رفع اشکال مورد ۱۴)

| تست | وضعیت |
|---|---|
| test_admin_layout_includes_collapsible_mobile_sidebar_markup | Not Executed |
| test_user_management_page_renders_both_table_and_mobile_card_layout | Not Executed |
| test_login_form_labels_are_linked_to_inputs_via_id_and_for | Not Executed |
| test_register_form_labels_are_linked_to_inputs_via_id_and_for | Not Executed |

### `tests/Feature/Api/AuthApiTest.php`

| تست | وضعیت |
|---|---|
| test_login_issues_token_without_creating_web_session | Not Executed |
| test_personal_access_tokens_table_exists (Revision 3) | Not Executed |
| test_successful_login_creates_a_real_personal_access_token_record (Revision 3) | Not Executed |
| test_login_rejects_invalid_credentials | Not Executed |
| test_banned_user_cannot_obtain_api_token | Not Executed |
| test_suspended_user_cannot_obtain_api_token | Not Executed |
| test_logout_revokes_the_current_access_token (Revision 3) | Not Executed |

### `tests/Feature/Api/ApiErrorFormatTest.php` (Revision 3 — جدید، رفع اشکال مورد ۹)

| تست | وضعیت |
|---|---|
| test_validation_error_uses_uniform_envelope_not_default_laravel_format | Not Executed |
| test_unauthenticated_request_uses_uniform_envelope | Not Executed |
| test_forbidden_via_policy_uses_uniform_envelope | Not Executed |
| test_undefined_api_route_uses_uniform_not_found_envelope | Not Executed |

### `tests/Feature/Auth/EmailVerificationTest.php` (مسیر وب)

| تست | وضعیت |
|---|---|
| test_email_can_be_verified_via_signed_url | Not Executed |
| test_invalid_verification_hash_is_rejected | Not Executed |

### `tests/Feature/Api/EmailVerificationApiTest.php` (Revision 3 — جدید، رفع اشکال مورد ۵)

پوشش کامل رفع اشکال Revision 3: در Revision 2، لینک ایمیل تأیید برای کاربر
ثبت‌نام‌شده از طریق API به Route وب (نیازمند Session) اشاره می‌کرد و هرگز
واقعاً قابل استفاده نبود. این فایل دقیقاً همان سناریوی واقعی (کلیک روی لینک
بدون هیچ Header Authorization) را تست می‌کند.

| تست | وضعیت |
|---|---|
| test_api_registration_sends_the_api_specific_verification_notification | Not Executed |
| test_generated_verification_link_points_to_the_api_route_not_the_web_route | Not Executed |
| test_clicking_the_api_verification_link_without_any_auth_header_verifies_the_email | Not Executed |
| test_api_verification_rejects_invalid_hash | Not Executed |
| test_api_verification_rejects_tampered_or_expired_signature | Not Executed |
| test_api_resend_uses_the_api_specific_notification | Not Executed |

### `tests/Feature/Auth/LoginTest.php`

| تست | وضعیت |
|---|---|
| test_user_can_login_with_correct_credentials | Not Executed |
| test_login_fails_with_wrong_password | Not Executed |
| test_login_is_rate_limited_after_repeated_failures | Not Executed |
| test_user_can_logout | Not Executed |

### `tests/Feature/Auth/PasswordResetTest.php`

| تست | وضعیت |
|---|---|
| test_reset_link_request_shows_same_message_for_existing_and_nonexistent_email | Not Executed |
| test_forgot_password_action_is_rate_limited_independently_of_route_middleware (Revision 3) | Not Executed |
| test_user_can_reset_password_with_valid_token | Not Executed |
| test_reset_password_action_is_rate_limited_independently_of_route_middleware (Revision 3) | Not Executed |
| test_reset_fails_with_invalid_token | Not Executed |

### `tests/Feature/Auth/RegistrationTest.php`

| تست | وضعیت |
|---|---|
| test_user_can_register_with_valid_data | Not Executed |
| test_duplicate_email_is_rejected | Not Executed |
| test_weak_password_is_rejected | Not Executed |
| test_register_action_is_rate_limited_independently_of_route_middleware (Revision 3) | Not Executed |
| test_unverified_user_cannot_access_dashboard | Not Executed |

### `tests/Feature/Auth/PasswordConfirmationTest.php` (Revision 3 — جدید)

| تست | وضعیت |
|---|---|
| test_correct_password_confirms_and_redirects | Not Executed |
| test_incorrect_password_is_rejected | Not Executed |
| test_password_confirmation_is_blocked_after_repeated_failed_attempts | Not Executed |

### `tests/Feature/Console/SeedOwnerCommandTest.php` (به‌روزشده Revision 3 — Audit Log)

| تست | وضعیت |
|---|---|
| test_command_creates_exactly_one_verified_active_owner (شامل بررسی Audit Log جدید) | Not Executed |
| test_command_refuses_to_create_second_owner_without_force | Not Executed |
| test_forcing_new_owner_removes_role_from_previous_owner_ensuring_single_owner (شامل بررسی Audit Log owner.create و owner.transfer_out) | Not Executed |

### `tests/Unit/AuditLogBypassTest.php` (Revision 3 — جدید، رفع اشکال مورد ۱۳)

| تست | وضعیت |
|---|---|
| test_eloquent_level_update_is_blocked | Not Executed |
| test_query_builder_bypasses_the_eloquent_append_only_guard | Not Executed |
| test_query_builder_bypasses_the_eloquent_append_only_guard_for_delete | Not Executed |

### `tests/Feature/Profile/PhoneDuplicateTest.php`

| تست | وضعیت |
|---|---|
| test_registering_with_differently_formatted_duplicate_phone_is_rejected | Not Executed |
| test_profile_update_rejects_duplicate_phone_with_clear_persian_message | Not Executed |
| test_user_can_update_own_phone_to_same_value_without_duplicate_error | Not Executed |
| test_phone_with_and_without_leading_plus_is_treated_as_the_same_number (Revision 3 — رفع اشکال اصلی) | Not Executed |
| test_phone_with_persian_digits_is_treated_as_the_same_number_as_ascii_equivalent (Revision 3) | Not Executed |

### `tests/Feature/Profile/PrivacySettingsTest.php`

| تست | وضعیت |
|---|---|
| test_user_can_toggle_contact_visibility | Not Executed |

### `tests/Feature/Profile/ProfileUpdateTest.php`

| تست | وضعیت |
|---|---|
| test_authenticated_user_can_update_profile | Not Executed |
| test_uploading_new_avatar_deletes_old_avatar_file (Revision 3) | Not Executed |
| test_failed_transaction_deletes_newly_uploaded_avatar_and_leaves_old_file_untouched (Revision 3) | Not Executed |
| test_removing_avatar_deletes_the_file_from_storage (Revision 3) | Not Executed |
| test_duplicate_telegram_username_is_rejected | Not Executed |

### `tests/Feature/Pwa/PwaTest.php`

| تست | وضعیت |
|---|---|
| test_manifest_json_exists_and_references_existing_icon_files | Not Executed |
| test_icon_192_and_512_are_real_image_files_not_placeholders | Not Executed |
| test_service_worker_file_exists_and_excludes_sensitive_paths | Not Executed |
| test_service_worker_registration_script_is_wired_up_in_bootstrap_js | Not Executed |
| test_offline_fallback_route_is_reachable | Not Executed |

### `tests/Feature/Routing/RouteNamesTest.php`

| تست | وضعیت |
|---|---|
| test_no_duplicate_route_names_are_registered | Not Executed |
| test_web_and_api_verification_routes_have_distinct_names | Not Executed |

### `tests/Unit/PhoneEncryptionTest.php`

| تست | وضعیت |
|---|---|
| test_phone_attribute_is_encrypted_and_hashed_on_set | Not Executed |
| test_null_phone_clears_both_fields | Not Executed |
| test_phone_and_phone_hash_are_hidden_from_array_output | Not Executed |

### `tests/Unit/PhoneNormalizerTest.php` (Revision 3 — به‌روزشده طبق TD-009)

| تست | وضعیت |
|---|---|
| test_spaces_parentheses_and_dashes_are_removed | Not Executed |
| test_different_formats_of_same_number_normalize_identically | Not Executed |
| test_same_digits_with_and_without_leading_plus_normalize_identically (Revision 3 — رفع اشکال اصلی) | Not Executed |
| test_persian_digits_are_converted_to_ascii (Revision 3) | Not Executed |
| test_arabic_indic_digits_are_converted_to_ascii (Revision 3) | Not Executed |
| test_persian_digits_with_plus_normalize_same_as_ascii_equivalent (Revision 3) | Not Executed |
| test_hash_is_deterministic_for_normalized_value | Not Executed |
| test_valid_format_detection | Not Executed |
| test_empty_input_normalizes_to_empty_string (Revision 3) | Not Executed |

### `tests/Unit/RoleHierarchyTest.php`

| تست | وضعیت |
|---|---|
| test_owner_can_grant_any_non_owner_role | Not Executed |
| test_owner_role_can_never_be_granted_through_canGrant | Not Executed |
| test_admin_cannot_grant_equal_or_higher_rank | Not Executed |
| test_admin_can_grant_lower_rank | Not Executed |
| test_empty_actor_roles_cannot_grant_anything | Not Executed |
| test_is_staff_role_detection | Not Executed |
| test_actor_can_act_on_lower_rank_target | Not Executed |
| test_actor_cannot_act_on_equal_or_higher_rank_target | Not Executed |
| test_only_owner_can_act_on_owner | Not Executed |

**جمع کل: 75 تست نوشته‌شده در 18 فایل، همگی Not Executed.**

هیچ خروجی تست، Screenshot یا نتیجه فرضی در این سند یا هر سند دیگر این تحویل درج نشده است.
