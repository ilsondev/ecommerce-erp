<?php

namespace App\Http\Controllers;

use App\Actions\Products\SaveProductVariants;
use App\Http\Requests\SaveProductVariantsRequest;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProductVariantController extends Controller
{
    public function update(SaveProductVariantsRequest $request, Tenant $currentTenant, Product $product, SaveProductVariants $saveProductVariants): RedirectResponse
    {
        $saveProductVariants->handle($product, $request->user(), $request->validated('variants'), $request->filled('stock_destination_index') ? $request->integer('stock_destination_index') : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Grade de variações salva.']);

        return to_route('products.edit', [$currentTenant, $product]);
    }
}
