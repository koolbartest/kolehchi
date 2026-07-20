<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 2 Slice 4 — عملیات مدیریتی آگهی از طریق API
 * (approve/reject/suspend/restore/archive). هر متد فقط یک Wrapper نازک
 * روی AdvertisementService است — هیچ قانون گردش‌کار/مجوزدهی اینجا تکرار
 * نمی‌شود (رجوع به docblock AdvertisementService و AdvertisementPolicy).
 *
 * این Controller زیر Route Group موجود `/api/v1/admin`
 * (middleware: admin.staff, account.active, verified — رجوع به
 * routes/api.php) ثبت می‌شود؛ محدودیت دقیق‌تر («فقط Moderator با Permission
 * صریح manage-advertisements») همچنان توسط
 * AdvertisementPolicy::canModerate() از طریق خود Service اجرا می‌شود، نه
 * اینجا.
 */
class AdvertisementController extends Controller
{
    use ApiResponses;

    public function __construct(private readonly AdvertisementService $advertisements)
    {
    }

    public function approve(Request $request, Advertisement $advertisement): JsonResponse
    {
        $advertisement = $this->advertisements->approve($request->user(), $advertisement);

        return $this->success(new AdvertisementResource($advertisement->load('user')));
    }

    public function reject(Request $request, Advertisement $advertisement): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $advertisement = $this->advertisements->reject($request->user(), $advertisement, $data['reason'] ?? null);

        return $this->success(new AdvertisementResource($advertisement->load('user')));
    }

    public function suspend(Request $request, Advertisement $advertisement): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $advertisement = $this->advertisements->suspend($request->user(), $advertisement, $data['reason'] ?? null);

        return $this->success(new AdvertisementResource($advertisement->load('user')));
    }

    public function restore(Request $request, Advertisement $advertisement): JsonResponse
    {
        $advertisement = $this->advertisements->restore($request->user(), $advertisement);

        return $this->success(new AdvertisementResource($advertisement->load('user')));
    }

    public function archive(Request $request, Advertisement $advertisement): JsonResponse
    {
        $advertisement = $this->advertisements->archive($request->user(), $advertisement);

        return $this->success(new AdvertisementResource($advertisement->load('user')));
    }
}
