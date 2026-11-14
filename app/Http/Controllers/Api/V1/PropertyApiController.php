<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Property\OperatingRegion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PropertyApiController extends Controller
{
    public function properties(Request $request): JsonResponse
    {
        $agentId = (int) $request->attributes->get('property_api_agent_user_id');
        $properties = DB::table('properties')
            ->where('agent_user_id', $agentId)
            ->select(['id', 'name', 'code', 'address_line', 'city', 'country', 'management_status', 'created_at', 'updated_at'])
            ->selectRaw('? as currency', [OperatingRegion::currencyForAgentId($agentId)])
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return response()->json($this->page($properties));
    }

    public function units(Request $request): JsonResponse
    {
        $agentId = (int) $request->attributes->get('property_api_agent_user_id');
        $units = DB::table('property_units as units')
            ->join('properties', 'properties.id', '=', 'units.property_id')
            ->where('properties.agent_user_id', $agentId)
            ->select([
                'units.id', 'units.property_id', 'properties.name as property_name',
                'units.label', 'units.unit_type', 'units.bedrooms', 'units.rent_amount',
                'units.status', 'units.available_from', 'units.updated_at',
            ])
            ->selectRaw('? as currency', [OperatingRegion::currencyForAgentId($agentId)])
            ->orderBy('units.id')
            ->paginate($this->perPage($request));

        return response()->json($this->page($units));
    }

    public function propertyUnits(Request $request, int $property): JsonResponse
    {
        $agentId = (int) $request->attributes->get('property_api_agent_user_id');
        $propertyExists = DB::table('properties')->where('agent_user_id', $agentId)->where('id', $property)->exists();
        if (! $propertyExists) {
            return response()->json(['message' => 'Property not found.'], 404);
        }

        $units = DB::table('property_units')
            ->where('property_id', $property)
            ->select(['id', 'property_id', 'label', 'unit_type', 'bedrooms', 'rent_amount', 'status', 'available_from', 'updated_at'])
            ->selectRaw('? as currency', [OperatingRegion::currencyForAgentId($agentId)])
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return response()->json($this->page($units));
    }

    private function perPage(Request $request): int
    {
        return min(100, max(1, (int) $request->query('per_page', 25)));
    }

    private function page($paginator): array
    {
        return [
            'data' => $paginator->items(),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}
