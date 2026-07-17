<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * نقطه واحد ثبت Audit Log برای همه عملیات حساس Staff.
 * طبق ROLE_PERMISSION_MATRIX.md و SECURITY_PRIVACY_BASELINE.md:
 * تغییر Role، Suspend/Ban، تأیید Verification/Payment، Moderation،
 * تغییر Settings و تغییر Advertisement باید همیشه از این سرویس عبور کنند.
 *
 * Revision 2 — رفع اشکالات گزارش‌شده در بازبینی مستقل:
 * - Redaction اکنون Recursive است (آرایه‌های تودرتو هم پوشش داده می‌شوند)،
 *   نه فقط سطح اول کلیدها.
 * - فهرست کلیدهای حساس گسترش یافت: password, token, secret, authorization,
 *   cookie, phone (و مشتقات آن)، api_key، remember_token، access_token، session.
 * - طول user_agent قبل از ذخیره به طول ستون Database (255) محدود می‌شود
 *   تا خطای Truncation در MySQL رخ ندهد.
 *
 * توجه (Revision 3 مورد ۱۳): این سرویس تنها نقطه *پیشنهادی* نوشتن است؛
 * قید Append-only واقعی در سطح Model (App\Models\AdminAuditLog::booted())
 * اجرا می‌شود، نه اینجا. رجوع به محدودیت مستندشده کامل (Query Builder
 * Bypass) در docblock همان مدل.
 */
class AuditLogService
{
    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'token',
        'secret',
        'authorization',
        'cookie',
        'phone',
        'api_key',
        'apikey',
        'remember_token',
        'access_token',
        'session',
    ];

    private const USER_AGENT_MAX_LENGTH = 255;

    public function log(
        ?User $actor,
        string $action,
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        ?array $before = null,
        ?array $after = null,
        ?Request $request = null,
    ): AdminAuditLog {
        return AdminAuditLog::create([
            'actor_user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before_json' => $before ? $this->redactRecursive($before) : null,
            'after_json' => $after ? $this->redactRecursive($after) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $this->truncateUserAgent($request?->userAgent()),
        ]);
    }

    /**
     * حذف احتیاطیِ فیلدهای حساس شناخته‌شده در تمام سطوح آرایه، حتی اگر
     * فراخوان فراموش کرده باشد آن‌ها را حذف کند (Defense in depth).
     */
    private function redactRecursive(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $data[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->redactRecursive($value);
            }
        }

        return $data;
    }

    private function isSensitiveKey(string $key): bool
    {
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (stripos($key, $fragment) !== false) {
                return true;
            }
        }

        return false;
    }

    private function truncateUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        return mb_substr($userAgent, 0, self::USER_AGENT_MAX_LENGTH);
    }
}
