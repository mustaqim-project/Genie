<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Quotation;
use App\Models\SalesmanLocationPing;
use App\Models\SalesVisit;
use App\Services\Tracking\FieldTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileFieldAndCrmController extends Controller
{
    public function liveSalesmen(Request $request, FieldTrackingService $trackingService): JsonResponse
    {
        $user = $request->user();
        $date = $request->query('date', now()->toDateString());
        $data = $trackingService->getLiveSalesmenStatus($date);
        if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['crm.manage', 'hrm.view'])) {
            $data = $data->where('user_id', $user->id);
        }

        return response()->json([
            'success' => true,
            'data' => $data->values(),
        ]);
    }

    public function pingLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy_m' => 'nullable|integer|min:0|max:10000',
            'speed_kmh' => 'nullable|numeric|min:0|max:400',
            'heading' => 'nullable|integer|min:0|max:360',
            'battery_level' => 'nullable|integer|min:0|max:100',
            'is_mock_location' => 'nullable|boolean',
            'activity_type' => 'nullable|in:IDLE,MOVING,AT_CLIENT',
            'current_client_id' => 'nullable|uuid|exists:clients,id',
        ]);

        $user = $request->user();
        $employee = Employee::where('user_id', $user->id)->first();

        $ping = SalesmanLocationPing::create([
            'sales_user_id' => $user->id,
            'employee_id' => $employee?->id,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'accuracy_m' => $validated['accuracy_m'] ?? null,
            'speed_kmh' => $validated['speed_kmh'] ?? null,
            'heading' => $validated['heading'] ?? null,
            'battery_level' => $validated['battery_level'] ?? null,
            'is_mock_location' => (bool) ($validated['is_mock_location'] ?? false),
            'activity_type' => $validated['activity_type'] ?? 'MOVING',
            'current_client_id' => $validated['current_client_id'] ?? null,
            'recorded_at' => now(),
        ]);

        return response()->json(['success' => true, 'data' => $ping], 201);
    }

    public function dailyRoute(Request $request, FieldTrackingService $trackingService): JsonResponse
    {
        $user = $request->user();
        $salesUserId = $request->query('sales_user_id', $user->id);
        if ($salesUserId !== $user->id && !$user->isSuperAdmin() && !$user->hasAnyPermission(['crm.manage', 'hrm.view'])) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Anda tidak memiliki akses melihat rute harian pegawai lain.',
            ], 403);
        }

        $date = $request->query('date', now()->toDateString());

        return response()->json([
            'success' => true,
            'data' => $trackingService->getDailyRoute($salesUserId, $date),
        ]);
    }

    public function targets(Request $request, FieldTrackingService $trackingService): JsonResponse
    {
        $user = $request->user();
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);
        $data = collect($trackingService->getTargetsAndAchievements($year, $month));
        if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['crm.manage', 'hrm.view'])) {
            $data = $data->where('sales_user_id', $user->id)->values();
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function visits(Request $request): JsonResponse
    {
        $visits = SalesVisit::with('client:id,name,address')
            ->where('sales_user_id', $request->user()->id)
            ->latest('check_in_time')
            ->paginate(20);

        return response()->json(['success' => true, 'data' => $visits]);
    }

    public function visitCheckIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => 'required|uuid|exists:clients,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'out_of_radius_reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string',
        ]);

        $client = Client::findOrFail($validated['client_id']);
        $clientLat = $client->latitude ?? $validated['latitude'];
        $clientLng = $client->longitude ?? $validated['longitude'];
        $distanceMeters = FieldTrackingService::haversineMeters((float) $validated['latitude'], (float) $validated['longitude'], (float) $clientLat, (float) $clientLng);
        $isOutOfRadius = $distanceMeters > 200.0;

        if ($isOutOfRadius && empty($validated['out_of_radius_reason'])) {
            return response()->json([
                'success' => false,
                'message' => "Anda berada {$distanceMeters}m di luar radius klien (>200m). Sertakan alasan tertulis.",
            ], 422);
        }

        $visit = SalesVisit::create([
            'sales_user_id' => $request->user()->id,
            'client_id' => $client->id,
            'check_in_time' => now(),
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'distance_meters' => $distanceMeters,
            'is_out_of_radius' => $isOutOfRadius,
            'out_of_radius_reason' => $isOutOfRadius ? $validated['out_of_radius_reason'] : null,
            'result_status' => 'FOLLOW_UP_REQUIRED',
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json(['success' => true, 'data' => $visit], 201);
    }

    public function visitCheckOut(string $id, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'result_status' => 'required|in:INTERESTED,DEAL_CLOSE,FOLLOW_UP_REQUIRED,REJECTED,NEEDS_QUOTATION',
            'notes' => 'required|string',
            'deal_value_idr' => 'nullable|numeric|min:0',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $visit = SalesVisit::where('sales_user_id', $request->user()->id)->findOrFail($id);
        $now = now();
        $visit->update([
            'check_out_time' => $now,
            'check_out_latitude' => $validated['latitude'] ?? $visit->latitude,
            'check_out_longitude' => $validated['longitude'] ?? $visit->longitude,
            'duration_minutes' => $visit->check_in_time ? (int) $visit->check_in_time->diffInMinutes($now) : null,
            'result_status' => $validated['result_status'],
            'deal_value_idr' => $validated['deal_value_idr'] ?? $visit->deal_value_idr,
            'notes' => $validated['notes'],
        ]);

        return response()->json(['success' => true, 'data' => $visit]);
    }

    public function clients(Request $request): JsonResponse
    {
        $query = Client::query()->orderBy('name');
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }

        return response()->json(['success' => true, 'data' => $query->paginate(20)]);
    }

    public function quotations(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Quotation::with('client:id,name')->latest()->paginate(20),
        ]);
    }

    public function storeClient(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'npwp' => 'nullable|string|max:35',
            'nib' => 'nullable|string|max:35',
            'pic_name' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $nextNum = Client::withTrashed()->count() + 1;
        do {
            $code = 'CLI-' . date('Ym') . '-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (Client::withTrashed()->where('code', $code)->exists());

        $client = Client::create([
            'code' => $code,
            'name' => trim($validated['name']),
            'npwp' => $validated['npwp'] ?? null,
            'nib' => $validated['nib'] ?? null,
            'pic_name' => $validated['pic_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'is_active' => true,
        ]);

        return response()->json(['success' => true, 'data' => $client], 201);
    }

    public function activityReport(Request $request, FieldTrackingService $trackingService): JsonResponse
    {
        $user = $request->user();
        $requestedSalesId = $request->query('sales_user_id');
        if (
            !$user->isSuperAdmin()
            && !$user->hasAnyPermission(['crm.manage', 'hrm.view'])
        ) {
            $requestedSalesId = $user->id;
        }

        $startDate = $request->query('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', now()->toDateString());

        return response()->json([
            'success' => true,
            'data' => $trackingService->getFieldActivityReport($startDate, $endDate, $requestedSalesId),
        ]);
    }

    public function inbox(): JsonResponse
    {
        $conversations = \App\Models\CrmConversation::with(['contact.client:id,name', 'messages' => fn ($q) => $q->latest()->take(5)])
            ->latest('last_message_at')
            ->take(30)
            ->get();

        return response()->json(['success' => true, 'data' => $conversations]);
    }
}
