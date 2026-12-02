<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\ApprovalCenterController;
use App\Http\Controllers\Controller;
use App\Services\MasterData\DynamicMasterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MobileMasterAndApprovalController extends Controller
{
    public function __construct(
        protected DynamicMasterService $masterService,
        protected ApprovalCenterController $approvalCenter
    ) {}

    protected function denyIfUnauthorized(Request $request, string $type, string $mode): ?JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if ($user->isSuperAdmin()) {
            return null;
        }

        $required = $this->masterService->requiredPermissions($type, $mode);
        foreach ($required as $perm) {
            if ($user->hasPermission($perm)) {
                return null;
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Forbidden: Anda tidak memiliki izin (' . implode('|', $required) . ').',
        ], 403);
    }

    public function listMaster(Request $request, string $type): JsonResponse
    {
        try {
            if ($resp = $this->denyIfUnauthorized($request, $type, 'read')) {
                return $resp;
            }

            $result = $this->masterService->list($type, $request->query());

            return response()->json(['success' => true, ...$result]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    public function storeMaster(Request $request, string $type): JsonResponse
    {
        try {
            if ($resp = $this->denyIfUnauthorized($request, $type, 'write')) {
                return $resp;
            }

            $result = $this->masterService->create($type, $request->all());

            return response()->json(['success' => true, ...$result], 201);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal.', 'errors' => $e->errors()], 422);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    public function updateMaster(Request $request, string $type, string $id): JsonResponse
    {
        try {
            if ($resp = $this->denyIfUnauthorized($request, $type, 'write')) {
                return $resp;
            }

            $result = $this->masterService->update($type, $id, $request->all());

            return response()->json(['success' => true, ...$result]);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Validasi gagal.', 'errors' => $e->errors()], 422);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    public function destroyMaster(Request $request, string $type, string $id): JsonResponse
    {
        try {
            if ($resp = $this->denyIfUnauthorized($request, $type, 'write')) {
                return $resp;
            }

            $result = $this->masterService->softDelete($type, $id, $request->input('reason'));

            return response()->json(['success' => true, ...$result]);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        }
    }

    public function pendingApprovals(Request $request): JsonResponse
    {
        $user = $request->user();
        $module = $request->query('module');
        $bucket = strtoupper((string) $request->query('status_bucket', 'PENDING'));

        $items = $this->approvalCenter->getUnifiedApprovalsForUser($user, $module);
        if ($bucket !== 'ALL') {
            $items = $items->where('status_bucket', $bucket)->values();
        }

        return response()->json([
            'success' => true,
            'count' => $items->count(),
            'items' => $items->all(),
        ]);
    }

    public function decideApproval(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'source_type' => 'required|string',
            'source_id' => 'required|string',
            'decision' => 'required|in:APPROVE,REJECT',
            'reason' => 'required_if:decision,REJECT|nullable|string|max:500',
        ], [
            'reason.required_if' => 'Alasan penolakan wajib diisi saat melakukan REJECT.',
        ]);

        try {
            $message = $this->approvalCenter->applyDecision(
                $request->user(),
                $validated['source_type'],
                $validated['source_id'],
                $validated['decision'],
                (string) ($validated['reason'] ?? ''),
                $request
            );

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
