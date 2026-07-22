<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Services\AdvertisementQueryService;
use App\Services\AdvertisementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 2 Slice 3 — پایه فقط‌خواندنی /api/v1/advertisements (index/show).
 * Phase 2 Slice 4 — عملیات نوشتاری مالک (store/update). هیچ منطق
 * فیلتر/جست‌وجو یا گردش‌کار کسب‌وکاری اینجا نوشته نمی‌شود؛ فیلتر/جست‌وجو از
 * AdvertisementQueryService می‌آید، ثبت/ویرایش از AdvertisementService
 * (رجوع به docblock هر کلاس). این Controller فقط سه مسئولیت دارد: Validate
 * ورودی (فقط شکل/نوع داده — نه قوانین کسب‌وکار مثل مالکیت یا وضعیت حساب،
 * که در Service/Policy اجرا می‌شوند)، فراخوانی سرویس، و قالب‌بندی خروجی با
 * AdvertisementResource.
 */
class AdvertisementController extends Controller
{
    use ApiResponses;

    public function __construct(
        private readonly AdvertisementQueryService $advertisements,
        private readonly AdvertisementService $advertisementService,
    ) {
    }

    /**
     * ولیدیشن مشترک store/update: فقط شکل/نوع داده هر Advertisement::MATERIAL_FIELDS.
     * $requireCoreFields فقط برای store (POST) لازم است — type/title همیشه
     * باید حاضر باشند؛ برای update (PATCH) با 'sometimes' فقط اگر ارسال
     * شده باشند بررسی می‌شوند (ویرایش جزئی). محدودسازی واقعی این‌که کدام
     * فیلد واقعاً اعمال شود همچنان توسط
     * AdvertisementService::onlyMaterialFields() انجام می‌شود؛ این Rules
     * فقط از ورود یک مقدار بدشکل (مثل type نامعتبر یا price منفی) جلوگیری
     * می‌کند.
     */
    private function materialFieldRules(bool $requireCoreFields): array
    {
        $presence = $requireCoreFields ? 'required' : 'sometimes';

        return [
            'type' => [$presence, Rule::in(Advertisement::TYPES)],
            'origin_country' => ['sometimes', 'nullable', 'string', 'max:2'],
            'origin_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'destination_country' => ['sometimes', 'nullable', 'string', 'max:2'],
            'destination_city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'travel_date' => ['sometimes', 'nullable', 'date'],
            'title' => [$presence, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'price' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'nullable', 'string', 'max:3'],
            'meta_json' => ['sometimes', 'nullable', 'array'],
        ];
    }

    /**
     * ثبت آگهی جدید. مالک همیشه actor واقعی (`$request->user()`) است، نه
     * هر user_id ای که در بدنه درخواست ارسال شود — تضمین این مرز داخل
     * AdvertisementService::create() انجام می‌شود (فقط MATERIAL_FIELDS از
     * ورودی خوانده می‌شود). وضعیت اولیه (published فوری برای بار/همسفر،
     * pending_review برای مسافر) هم تصمیم Service است، نه اینجا.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->materialFieldRules(requireCoreFields: true));

        try {
            $advertisement = $this->advertisementService->create($request->user(), $data);
        } catch (AdvertisementEligibilityException $e) {
            return $this->fail('ADVERTISEMENT_NOT_ELIGIBLE', __('advertisements.'.$e->reason), [], 422);
        }

        return $this->success(new AdvertisementResource($advertisement->load('user')), [], 201);
    }

    /**
     * ویرایش آگهی موجود. عمداً بدون فیلتر isPubliclyVisible روی Route Model
     * Binding (برخلاف show()) — چون مالک باید بتواند آگهی pending_review/
     * rejected خودش را هم ویرایش کند، و Staff باید به هر Status ای دسترسی
     * داشته باشد؛ تصمیم واقعی مجاز/غیرمجاز بودن کاملاً به
     * AdvertisementPolicy::update() (از طریق AdvertisementService::update())
     * واگذار می‌شود.
     */
    public function update(Request $request, Advertisement $advertisement): JsonResponse
    {
        $data = $request->validate($this->materialFieldRules(requireCoreFields: false));

        $advertisement = $this->advertisementService->update($request->user(), $advertisement, $data);

        return $this->success(new AdvertisementResource($advertisement->load('user')));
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
