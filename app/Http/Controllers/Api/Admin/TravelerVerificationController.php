<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Http\Resources\TravelerVerificationResource;
use App\Models\TravelerVerification;
use App\Services\TravelerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 2 Slice 10B-1 — reviewer-only workflow actions
 * (approve/reject/expire). Each method is a thin wrapper over
 * TravelerVerificationService — no authorization or transition rule is
 * repeated here (see TravelerVerificationService/TravelerVerificationPolicy
 * docblocks). Registered under the existing `/api/v1/admin` group
 * (admin.staff, account.active, verified — see routes/api.php); the finer
 * "who may actually moderate" restriction
 * (TravelerVerificationPolicy::canModerate()) still runs one layer down,
 * inside the Service.
 */
class TravelerVerificationController extends Controller
{
    use ApiResponses;

    public function __construct(private readonly TravelerVerificationService $travelerVerifications)
    {
    }

    public function approve(Request $request, TravelerVerification $travelerVerification): JsonResponse
    {
        $verification = $this->travelerVerifications->approve($request->user(), $travelerVerification);

        return $this->success(new TravelerVerificationResource($verification->load('user')));
    }

    public function reject(Request $request, TravelerVerification $travelerVerification): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $verification = $this->travelerVerifications->reject($request->user(), $travelerVerification, $data['reason'] ?? null);

        return $this->success(new TravelerVerificationResource($verification->load('user')));
    }

    public function expire(Request $request, TravelerVerification $travelerVerification): JsonResponse
    {
        $verification = $this->travelerVerifications->expire($request->user(), $travelerVerification);

        return $this->success(new TravelerVerificationResource($verification->load('user')));
    }
}
