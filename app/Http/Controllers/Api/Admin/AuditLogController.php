<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    use ApiResponses;

    /**
     * رفع اشکال Revision 4 مورد ۱۳: همان محدودیت per_page (حداقل ۱،
     * حداکثر ۱۰۰) که روی Api\Admin\UserController::index() اعمال شد،
     * اینجا هم اعمال می‌شود — بدون این محدودیت یک actor (حتی Staff
     * معتبر) می‌توانست با per_page بسیار بزرگ کل جدول Audit Log را در
     * یک درخواست بخواهد.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', AdminAuditLog::class);

        $actor = $request->user();
        $query = AdminAuditLog::query()->with('actor')->orderByDesc('created_at');

        if (! $actor->hasAnyRole(['owner', 'super_admin'])) {
            $query->where('actor_user_id', $actor->id);
        }

        $perPage = min(100, max(1, $request->integer('per_page', 30)));

        $logs = $query->paginate($perPage);

        return $this->success($logs->items(), ['current_page' => $logs->currentPage(), 'last_page' => $logs->lastPage()]);
    }
}
