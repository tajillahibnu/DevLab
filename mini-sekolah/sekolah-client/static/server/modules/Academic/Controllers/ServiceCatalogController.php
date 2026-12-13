<?php

namespace Modules\Academic\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\SchoolServiceCatalog;
use Modules\Academic\Models\StudentServiceRequest;

class ServiceCatalogController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'services' => SchoolServiceCatalog::orderBy('category')->orderBy('name')->get(),
            'requests' => StudentServiceRequest::with(['student', 'catalog', 'requestedBy'])
                ->orderByDesc('id')
                ->limit(100)
                ->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24', 'unique:school_service_catalog,code'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(['surat', 'legalisir', 'ujian', 'ekstrakurikuler', 'lab'])],
            'fee_idr' => ['required', 'integer', 'min:0'],
        ]);

        return response()->json(['service' => SchoolServiceCatalog::create($data)], 201);
    }

    public function update(Request $request, SchoolServiceCatalog $service): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'category' => ['sometimes', Rule::in(['surat', 'legalisir', 'ujian', 'ekstrakurikuler', 'lab'])],
            'fee_idr' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $service->update($data);

        return response()->json(['service' => $service->fresh()]);
    }

    public function requestService(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'service_catalog_id' => ['required', 'exists:school_service_catalog,id'],
            'result_note' => ['nullable', 'string', 'max:500'],
        ]);

        $catalog = SchoolServiceCatalog::findOrFail($data['service_catalog_id']);

        $req = StudentServiceRequest::create([
            'request_code' => 'SRV-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'student_id' => $data['student_id'],
            'service_catalog_id' => $catalog->id,
            'requested_by_user_id' => $request->user()?->id,
            'status' => 'requested',
            'result_note' => $data['result_note'] ?? null,
            'fee_idr' => $catalog->fee_idr,
        ])->load(['student', 'catalog', 'requestedBy']);

        return response()->json(['service_request' => $req], 201);
    }

    public function completeRequest(Request $request, StudentServiceRequest $serviceRequest): JsonResponse
    {
        $data = $request->validate([
            'result_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $serviceRequest->update([
            'status' => 'completed',
            'result_note' => $data['result_note'] ?? $serviceRequest->result_note,
            'completed_at' => now(),
        ]);

        return response()->json(['service_request' => $serviceRequest->fresh()->load(['student', 'catalog', 'requestedBy'])]);
    }
}
