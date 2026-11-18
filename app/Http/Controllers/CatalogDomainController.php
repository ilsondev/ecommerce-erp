<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\CatalogDomains;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogDomainController extends Controller
{
    public function __invoke(Request $request, Tenant $currentTenant, CatalogDomains $domains): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'selected' => ['nullable', 'integer']]);

        return response()->json(['categories' => $domains->categories($data['search'] ?? '', isset($data['selected']) ? (int) $data['selected'] : null)]);
    }
}
