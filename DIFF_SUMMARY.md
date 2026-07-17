# DIFF SUMMARY — phase-1 (Revision 1) → phase1-r2 (Revision 2)

خروجی واقعی `git diff --stat phase-1 phase1-r2` از مخزن داخلی این پروژه (نه ادعا؛ این دستور Git است، نه اجرای PHP، پس در محیط تولید این کد قابل اجرا بود):

```
 .env.example                                       |   5 +
 CHANGELOG.md                                       |  72 ++++--
 INSTALL_CPANEL.md                                  |   2 +
 INSTALL_LOCAL.md                                   |   6 +
 KNOWN_ISSUES.md                                    |  14 +-
 README.md                                          |  90 +++++--
 REVIEW_FIXES.md                                    | 150 ++++++++++++
 TEST_PLAN.md                                       | 265 ++++++++++++++++-----
 app/Console/Commands/SeedOwnerCommand.php          |  62 +++--
 app/Http/Concerns/RequiresPasswordConfirmation.php |  34 +++
 .../Controllers/Api/Admin/SettingController.php    |  46 +++-
 app/Http/Controllers/Api/AuthController.php        |  33 ++-
 app/Http/Controllers/Api/ProfileController.php     |  34 ++-
 .../Auth/ConfirmablePasswordController.php         |  47 ++++
 app/Http/Livewire/Admin/SettingsManager.php        |  65 ++++-
 app/Http/Livewire/Admin/UserManagement.php         | 147 ++++++++----
 app/Http/Livewire/Auth/Login.php                   |   4 +-
 app/Http/Livewire/Auth/Register.php                |   7 +-
 app/Http/Livewire/Auth/ResetPassword.php           |   5 +-
 app/Http/Livewire/Profile/ChangePassword.php       |   3 +-
 app/Http/Livewire/Profile/EditProfile.php          |  56 ++++-
 app/Http/Middleware/EnsureAccountActive.php        |   2 +-
 app/Http/Middleware/EnsureIsAdminStaff.php         |   2 +-
 app/Models/AdminAuditLog.php                       |  20 +-
 app/Models/User.php                                |   7 +-
 app/Policies/SettingPolicy.php                     |  12 +-
 app/Policies/UserPolicy.php                        |  56 ++++-
 app/Rules/UniquePhoneNumber.php                    |  46 ++++
 app/Services/AuditLogService.php                   |  70 +++++-
 app/Support/PasswordPolicy.php                     |  32 +++
 app/Support/PhoneNormalizer.php                    |  37 +++
 app/Support/RoleHierarchy.php                      |  63 ++++-
 app/Support/SettingsRegistry.php                   |  57 +++++
 bootstrap/app.php                                  |   4 +
 config/koolbar.php                                 |   3 +
 public/icons/README.md                             |   7 +-
 public/icons/icon-192.png                          | Bin 0 -> 2562 bytes
 public/icons/icon-512.png                          | Bin 0 -> 7938 bytes
 public/manifest.json                               |   4 +-
 public/sw.js                                       |  40 +++-
 resources/js/bootstrap.js                          |  13 +
 resources/lang/en/admin.php                        |  49 ++++
 resources/lang/en/auth.php                         |  54 +++++
 resources/lang/en/common.php                       |  21 ++
 resources/lang/en/profile.php                      |  31 +++
 resources/lang/fa/admin.php                        |  49 ++++
 resources/lang/fa/auth.php                         |  54 +++++
 resources/lang/fa/common.php                       |  21 ++
 resources/lang/fa/profile.php                      |  31 +++
 resources/views/auth/confirm-password.blade.php    |  30 +++
 resources/views/auth/verify-email.blade.php        |  16 +-
 resources/views/dashboard.blade.php                |  21 +-
 resources/views/layouts/admin.blade.php            |  14 +-
 resources/views/layouts/app.blade.php              |  10 +-
 resources/views/layouts/guest.blade.php            |   2 +-
 .../livewire/admin/audit-log-viewer.blade.php      |  16 +-
 resources/views/livewire/admin/dashboard.blade.php |  16 +-
 .../livewire/admin/settings-manager.blade.php      |  12 +-
 .../views/livewire/admin/user-management.blade.php |  22 +-
 .../views/livewire/auth/forgot-password.blade.php  |   8 +-
 resources/views/livewire/auth/login.blade.php      |  14 +-
 resources/views/livewire/auth/register.blade.php   |  16 +-
 .../views/livewire/auth/reset-password.blade.php   |   8 +-
 .../livewire/profile/change-password.blade.php     |  10 +-
 .../views/livewire/profile/edit-profile.blade.php  |  45 ++--
 resources/views/offline.blade.php                  |   6 +-
 resources/views/welcome.blade.php                  |  12 +-
 routes/api.php                                     |  10 +-
 routes/web.php                                     |  15 +-
 tests/Feature/Admin/AdminAccessTest.php            |  26 +-
 tests/Feature/Admin/AuditLogTest.php               |  64 ++++-
 tests/Feature/Admin/RolePermissionTest.php         |  74 +++++-
 tests/Feature/Admin/SettingsAccessTest.php         | 106 +++++++++
 tests/Feature/Api/AuthApiTest.php                  |  88 +++++++
 tests/Feature/Console/SeedOwnerCommandTest.php     |  84 +++++++
 tests/Feature/Profile/PhoneDuplicateTest.php       |  83 +++++++
 tests/Feature/Pwa/PwaTest.php                      |  70 ++++++
 tests/Feature/Routing/RouteNamesTest.php           |  41 ++++
 tests/Unit/PhoneNormalizerTest.php                 |  46 ++++
 tests/Unit/RoleHierarchyTest.php                   |  31 ++-
 80 files changed, 2527 insertions(+), 421 deletions(-)
```

## خلاصه

- ۸۰ فایل تغییر کرد؛ ۲۵۲۷ خط اضافه، ۴۲۱ خط حذف/جایگزین شد.
- فایل‌های کاملاً جدید: `REVIEW_FIXES.md`, `DIFF_SUMMARY.md`, `app/Http/Concerns/RequiresPasswordConfirmation.php`, `app/Http/Controllers/Auth/ConfirmablePasswordController.php`, `app/Rules/UniquePhoneNumber.php`, `app/Support/PasswordPolicy.php`, `app/Support/PhoneNormalizer.php`, `app/Support/SettingsRegistry.php`, `resources/views/auth/confirm-password.blade.php`, `resources/lang/fa/*.php` و `resources/lang/en/*.php` (۸ فایل)، ۹ فایل تست جدید (`SeedOwnerCommandTest`, `AuthApiTest`, `PhoneDuplicateTest`, `PhoneNormalizerTest`, `PwaTest`, `RouteNamesTest`, `SettingsAccessTest`)، `public/icons/icon-192.png`, `public/icons/icon-512.png`.
- بیشترین تغییر خطی: `app/Http/Livewire/Admin/UserManagement.php`، `app/Support/RoleHierarchy.php`، `app/Policies/UserPolicy.php`، `app/Services/AuditLogService.php`، `app/Console/Commands/SeedOwnerCommand.php`، `README.md`، `TEST_PLAN.md`، `KNOWN_ISSUES.md`.
- فایل مرجع اصلی پروژه (`KoolbarVancouver_Claude_Complete_Project_v1_FA.md`) در این Diff نیست چون هرگز داخل مخزن این پروژه (`~/build/koolbarvancouver`) نبوده — همیشه در `uploads/` جدا و Read-only مانده است.

نگاشت هر تغییر به ایراد گزارش‌شده در بازبینی مستقل، در `REVIEW_FIXES.md` آمده.
