<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordStockMovement
{
    public function handle(Product $product, User $user, int $quantity, string $reason, string $idempotencyKey, ?int $variantId = null): StockMovement
    {
        return DB::transaction(function () use ($product, $user, $quantity, $reason, $idempotencyKey, $variantId): StockMovement {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $existingMovement = $lockedProduct->stockMovements()->where('idempotency_key', $idempotencyKey)->first();

            if ($existingMovement) {
                if ($existingMovement->quantity !== $quantity || $existingMovement->reason !== $reason || $existingMovement->user_id !== $user->id || $existingMovement->product_variant_id !== $variantId) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Este identificador já foi usado em outra movimentação.']);
                }

                return $existingMovement;
            }

            $variant = null;
            if ($lockedProduct->variants()->exists()) {
                $variant = $lockedProduct->variants()->whereKey($variantId)->where('is_active', true)->lockForUpdate()->first();
                if (! $variant) {
                    throw ValidationException::withMessages(['product_variant_id' => 'Selecione uma variação ativa deste produto.']);
                }
            } elseif ($variantId !== null) {
                throw ValidationException::withMessages(['product_variant_id' => 'Esta variação não pertence ao produto.']);
            }
            $variantBalance = $variant ? $variant->stock_quantity + $quantity : null;
            $balance = $lockedProduct->stock_quantity + $quantity;

            if ($quantity === 0 || abs($quantity) > 1000000 || $balance < 0 || $balance > 4294967295 || ($variantBalance !== null && ($variantBalance < 0 || $variantBalance > 4294967295))) {
                throw ValidationException::withMessages(['quantity' => 'A movimentação deve manter o estoque entre zero e 4.294.967.295 unidades.']);
            }

            $movement = $lockedProduct->stockMovements()->create([
                'user_id' => $user->id,
                'product_variant_id' => $variant?->id,
                'variant_balance_after' => $variantBalance,
                'quantity' => $quantity,
                'balance_after' => $balance,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
            ]);

            if ($variant) {
                $variant->forceFill(['stock_quantity' => $variantBalance])->save();
            }

            $lockedProduct->forceFill(['stock_quantity' => $balance])->save();

            return $movement;
        }, 3);
    }
}
