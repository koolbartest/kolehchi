<?php

namespace App\Http\Controllers\Api;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\TravelerVerificationResource;
use App\Models\TravelerVerification;
use App\Services\TravelerVerificationQueryService;
use App\Services\TravelerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Phase 2 Slice 10B-1 — thin authenticated API surface for the Registered
 * Traveler workflow, shared by owner and staff: index()/query() and
 * cancel() already branch on the actor internally (see
 * TravelerVerificationQueryService and TravelerVerificationPolicy::cancel()),
 * so one endpoint serves both without any role check duplicated here. No
 * business rule is written in this Controller — only input shape validation,
 * a service/query call, and TravelerVerificationResource formatting (same
 * three-responsibility rule as AdvertisementController).
 */
class TravelerVerificationController extends Controller
{
    use ApiResponses;

    public function __construct(
        private readonly TravelerVerificationQueryService $travelerVerifications,
        private readonly TravelerVerificationService $travelerVerificationService,
    ) {
    }

    private function materialFieldRules(): array
    {
        return [
            'advertisement_id' => ['nullable', 'integer'],
            'origin_country' => ['nullable', 'string', 'max:2'],
            'origin_city' => ['nullable', 'string', 'max:255'],
            'destination_country' => ['nullable', 'string', 'max:2'],
            'destination_city' => ['nullable', 'string', 'max:255'],
            'flight_date' => ['required', 'date'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * The actor is always $request->user() — TravelerVerificationService::
     * register() only reads TravelerVerification::MATERIAL_FIELDS from the
     * input, so a submitted user_id/status/reviewed_by is silently ignored,
     * never trusted.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->materialFieldRules());

        $verification = $this->travelerVerificationService->register($request->user(), $data);

        return $this->success(new TravelerVerificationResource($verification->load('user')), [], 201);
    }

    /**
     * Owner sees only their own requests; a reviewer (viewAnyStatus) sees
     * every request and may filter by status/user_id/advertisement_id/
     * due_for_expiration — the actual restriction happens inside
     * TravelerVerificationQueryService::query(), not here.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(TravelerVerification::STATUSES)],
            'user_id' => ['nullable', 'integer'],
            'advertisement_id' => ['nullable', 'integer'],
            'due_for_expiration' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer'],
        ]);

        $filters['due_for_expiration'] = $request->boolean('due_for_expiration', false);

        $perPage = min(100, max(1, $request->integer('per_page', 15)));

        $verifications = $this->travelerVerifications
            ->query($request->user(), $filters)
            ->with('user')
            ->paginate($perPage);

        return $this->success(TravelerVerificationResource::collection($verifications->items()), [
            'current_page' => $verifications->currentPage(),
            'last_page' => $verifications->lastPage(),
            'total' => $verifications->total(),
            'per_page' => $verifications->perPage(),
        ]);
    }

    public function show(Request $request, TravelerVerification $travelerVerification): JsonResponse
    {
        Gate::forUser($request->user())->authorize('view', $travelerVerification);

        return $this->success(new TravelerVerificationResource($travelerVerification->load('user')));
    }

    /**
     * Owner may cancel their own pending/approved request; staff may cancel
     * any — TravelerVerificationPolicy::cancel() and
     * TravelerVerificationService::cancel() enforce both branches, nothing
     * repeated here.
     */
    public function cancel(Request $request, TravelerVerification $travelerVerification): JsonResponse
    {
        $verification = $this->travelerVerificationService->cancel($request->user(), $travelerVerification);

        return $this->success(new TravelerVerificationResource($verification->load('user')));
    }
}
