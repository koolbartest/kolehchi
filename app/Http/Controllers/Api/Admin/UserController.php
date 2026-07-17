<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * فقط مشاهده در Phase 1 API Surface (طبق API_ENDPOINT_PLAN_V1.md بخش پایانی).
 * عملیات نوشتاری (suspend/ban/role) در Phase 1 فقط از طریق پنل وب (Livewire)
 * انجام می‌شود؛ Endpoint نوشتاری معادل در فازهای بعد اضافه می‌شود.
 */
class UserController extends Controller
{
    use ApiResponses;

    /**
     * رفع اشکالات Revision 4 مورد ۱۳:
     *
     * ۱) قبلاً شرط name/email داخل هیچ Closure ای گروه‌بندی نشده بود:
     *    `->where('name', ...)->orWhere('email', ...)` مستقیماً روی خود
     *    Query Builder فراخوانی می‌شد. وقتی status filter هم به‌عنوان یک
     *    `where` جداگانه بعد از آن اضافه می‌شد، SQL نهایی عملاً به‌صورت
     *    `WHERE name LIKE ? OR (email LIKE ? AND status = ?)` تفسیر
     *    می‌شد (چون AND در SQL نسبت به OR اولویت اجرا دارد) — یعنی
     *    ترکیب هم‌زمان Search+Status نتیجه اشتباه می‌داد (رکوردهایی که
     *    فقط name مطابقت داشت، مستقل از Status، هم برمی‌گشت). اکنون
     *    دقیقاً همان الگوی صحیح‌شده در Livewire\Admin\UserManagement
     *    استفاده می‌شود: شرط OR داخل یک Closure مستقل گروه‌بندی می‌شود
     *    (یک زوج پرانتز واقعی در SQL)، سپس status filter با AND جداگانه
     *    اعمال می‌شود.
     * ۲) `per_page` بدون هیچ محدودیتی مستقیماً از ورودی کاربر خوانده
     *    می‌شد — یک مقدار بسیار بزرگ (مثل per_page=999999) می‌توانست
     *    فشار غیرضروری/DoS-مانند روی دیتابیس وارد کند. اکنون بین ۱ و
     *    ۱۰۰ محدود می‌شود (همان محدودیت روی AuditLogController هم اعمال
     *    شده).
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        // رفع اشکال Revision 4 مورد ۱۴: مقدار status فیلتر باید فقط از
        // Enum واقعی وضعیت کاربر (User::STATUSES) باشد، نه هر رشته دلخواه.
        // برخلاف statusFilter در Livewire (که فقط یک Query بی‌اثر با
        // مقدار نامعتبر برمی‌گرداند)، اینجا چون یک API عمومی‌تر است با
        // یک خطای Validation صریح ۴۲۲ پاسخ داده می‌شود.
        $request->validate([
            'status' => ['nullable', Rule::in(User::STATUSES)],
        ]);

        $perPage = min(100, max(1, $request->integer('per_page', 20)));

        $users = User::query()
            ->when($request->string('search')->toString(), function ($q, $s) {
                $q->where(function ($q) use ($s) {
                    $q->where('name', 'like', "%{$s}%")
                        ->orWhere('email', 'like', "%{$s}%");
                });
            })
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->paginate($perPage);

        return $this->success($users->items(), [
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
            'total' => $users->total(),
        ]);
    }
}
