<?php

namespace App\Http\Controllers;

use App\Actions\Products\GenerateInternalBarcode;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProductBarcodeController extends Controller
{
    public function __invoke(Tenant $currentTenant, GenerateInternalBarcode $generateInternalBarcode): JsonResponse
    {
        Gate::authorize('create', [Product::class, $currentTenant]);

        return response()->json([
            'barcode' => $generateInternalBarcode->handle($currentTenant),
            'barcode_is_internal' => true,
        ]);
    }
}
