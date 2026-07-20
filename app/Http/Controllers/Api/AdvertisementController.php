<?php

namespace App\Http\Controllers\Api;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Services\AdvertisementQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 2 Slice 3 — پایه فقط‌خواندنی /api/v1/advertisements. هیچ منطق
 * فیلتر/جست‌وجویی اینجا نوشته نمی‌شود؛ همه از AdvertisementQueryService
 * می‌آید (رجوع به docblock آن کلاس). این Controller فقط سه مسئولیت دارد:
 * Validate ورودی، فراخوانی سرویس، و قالب‌بندی خروجی با AdvertisementResource.
 */
class AdvertisementController extends Controller
{
    use ApiResponses;

    public function __construct(private readonly AdvertisementQueryService $advertisements)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(Advertisement::TYPES)],
            'origin_country' => ['nullable', 'string', 'max:2'],
            'origin_city' => ['nullable', 'string', 'max:255'],
            'destination_country' => ['nullable', 'string', 'max:2'],
            'destination_city' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', 'integer'],
            'travel_date_from' => ['nullable', 'date'],
            'travel_date_to' => ['nullable', 'date'],
            'published_from' => ['nullable', 'date'],
            'published_to' => ['nullable', 'date'],
            'keyword' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer'],
        ]);

        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        $advertisements = $this->advertisements
            ->publicQuery($filters)
            ->with('user')
            ->paginate($perPage);

        return $this->success(AdvertisementResource::collection($advertisements->items()), [
            'current_page' => $advertisements->currentPage(),
            'last_page' => $advertisements->lastPage(),
            'total' => $advertisements->total(),
            'per_page' => $advertisements->perPage(),
        ]);
    }

    /**
     * ۴۰۴ (نه ۴۰۳) برای آگهی موجود اما غیرقابل‌مشاهده — عمداً بدون افشای
     * این‌که آیا رکورد اصلاً وجود دارد یا فقط قابل‌مشاهده نیست (رجوع به
     * الزام صریح این Slice). Route Model Binding خودش رکوردهای
     * Soft-deleted/ناموجود را قبل از رسیدن به اینجا با همان ۴۰۴ رد می‌کند.
     */
    public function show(Advertisement $advertisement): JsonResponse
    {
        if (! $advertisement->isPubliclyVisible()) {
            abort(404);
        }

        return $this->success(new AdvertisementResource($advertisement->load('user')));
    }
}
