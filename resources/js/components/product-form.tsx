import { useForm, useHttp, usePage } from '@inertiajs/react';
import { Barcode, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import CatalogCategorySelect from '@/components/catalog-category-select';
import InputError from '@/components/input-error';
import MercadoLivrePricingSimulator from '@/components/mercado-livre-pricing-simulator';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { internalBarcode, store, update } from '@/routes/products';
import type { TenantPricingSettings } from '@/types';
import type { Product, DomainOption } from '@/types/products';

const DEFAULT_PRICING_SETTINGS: TenantPricingSettings = {
    tax_rate: '4.00',
    ml_classic_fee_rate: '12.00',
    ml_premium_fee_rate: '17.00',
    ml_free_shipping_threshold: '79.00',
    ml_fixed_fee_below_threshold: '6.50',
    ml_free_shipping_cost: '21.00',
    default_packaging_cost: '1.50',
    default_target_margin: '15.00',
};

export default function ProductForm({
    product,
    categories,
    pricingSettings = DEFAULT_PRICING_SETTINGS,
    disabled = false,
}: {
    product?: Product;
    categories: DomainOption[];
    pricingSettings?: TenantPricingSettings;
    disabled?: boolean;
}) {
    const { currentTenant } = usePage().props;
    const form = useForm({
        catalog_category_id: product?.catalog_category_id?.toString() ?? '',
        sku: product?.sku ?? '',
        name: product?.name ?? '',
        description: product?.description ?? '',
        brand: product?.brand ?? '',
        barcode: product?.barcode ?? '',
        cost_price: product?.cost_price ?? '',
        price: product?.price ?? '',
        shipping_cost: product?.shipping_cost ?? '',
        packaging_cost: product?.packaging_cost ?? '',
    });

    const generator = useHttp<Record<string, never>, { barcode: string }>({});
    const [generationError, setGenerationError] = useState('');
    const hasInternalBarcode =
        /^04[0-9]{11}$/.test(form.data.barcode) ||
        (form.data.barcode === product?.barcode &&
            product?.barcode_is_internal === true);

    async function generateBarcode() {
        if (!currentTenant) return;
        setGenerationError('');
        try {
            const response = await generator.post(
                internalBarcode.url(currentTenant.slug),
            );
            form.setData('barcode', response.barcode);
            form.clearErrors('barcode');
        } catch {
            setGenerationError(
                'Não foi possível gerar o código interno. Tente novamente.',
            );
        }
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        if (!currentTenant) return;
        if (product) {
            form.patch(
                update.url({
                    current_tenant: currentTenant.slug,
                    product: product.id,
                }),
                { preserveScroll: true },
            );
        } else {
            form.post(store.url(currentTenant.slug));
        }
    }

    return (
        <form onSubmit={submit} className="space-y-6">
            <fieldset
                disabled={disabled || form.processing || generator.processing}
                className="grid gap-5 sm:grid-cols-2"
            >
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor="name">Nome do produto</Label>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        required
                        maxLength={255}
                        aria-invalid={!!form.errors.name}
                    />
                    <InputError message={form.errors.name} />
                </div>
                <CatalogCategorySelect
                    value={form.data.catalog_category_id}
                    options={categories}
                    onChange={(value) =>
                        form.setData('catalog_category_id', value)
                    }
                />
                <InputError
                    message={form.errors.catalog_category_id}
                    className="sm:col-span-2"
                />
                <div className="grid gap-2">
                    <Label htmlFor="sku">SKU</Label>
                    <Input
                        id="sku"
                        value={form.data.sku}
                        onChange={(event) =>
                            form.setData('sku', event.target.value)
                        }
                        required
                        maxLength={100}
                        aria-invalid={!!form.errors.sku}
                    />
                    <p className="text-xs text-muted-foreground">
                        Código de referência do produto. Cada combinação da
                        grade terá seu próprio SKU.
                    </p>
                    <InputError message={form.errors.sku} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="brand">Marca</Label>
                    <Input
                        id="brand"
                        value={form.data.brand}
                        onChange={(event) =>
                            form.setData('brand', event.target.value)
                        }
                        maxLength={100}
                    />
                    <InputError message={form.errors.brand} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="cost_price">Preço de custo (R$)</Label>
                    <Input
                        id="cost_price"
                        type="number"
                        min="0"
                        max="9999999999.99"
                        step="0.01"
                        placeholder="0,00"
                        value={form.data.cost_price}
                        onChange={(event) =>
                            form.setData('cost_price', event.target.value)
                        }
                        aria-invalid={!!form.errors.cost_price}
                    />
                    <p className="text-xs text-muted-foreground">
                        Custo de aquisição ou fabricação unitária para cálculo
                        de margem.
                    </p>
                    <InputError message={form.errors.cost_price} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="price">Preço padrão de venda (R$)</Label>
                    <Input
                        id="price"
                        type="number"
                        min="0"
                        max="9999999999.99"
                        step="0.01"
                        value={form.data.price}
                        onChange={(event) =>
                            form.setData('price', event.target.value)
                        }
                        required
                        aria-invalid={!!form.errors.price}
                    />
                    <p className="text-xs text-muted-foreground">
                        Digite manualmente ou aplique um cenário sugerido
                        abaixo.
                    </p>
                    <InputError message={form.errors.price} />
                </div>

                <div className="sm:col-span-2">
                    <MercadoLivrePricingSimulator
                        pricingSettings={pricingSettings}
                        costPrice={form.data.cost_price}
                        shippingCost={form.data.shipping_cost}
                        packagingCost={form.data.packaging_cost}
                        currentSalePrice={form.data.price}
                        disabled={disabled}
                        onCostPriceChange={(value) =>
                            form.setData('cost_price', value)
                        }
                        onShippingCostChange={(value) =>
                            form.setData('shipping_cost', value)
                        }
                        onPackagingCostChange={(value) =>
                            form.setData('packaging_cost', value)
                        }
                        onApplyPrice={(appliedPrice) => {
                            form.setData('price', appliedPrice);
                            form.clearErrors('price');
                        }}
                    />
                    <InputError
                        message={
                            form.errors.shipping_cost ||
                            form.errors.packaging_cost
                        }
                        className="mt-2"
                    />
                </div>

                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor="barcode">Código de barras (EAN/GTIN)</Label>
                    <div className="flex flex-wrap gap-2">
                        <Input
                            id="barcode"
                            value={form.data.barcode}
                            onChange={(event) => {
                                form.setData('barcode', event.target.value);
                                setGenerationError('');
                            }}
                            inputMode="numeric"
                            maxLength={14}
                            className="min-w-32 flex-1"
                            aria-describedby="barcode-help"
                            aria-invalid={!!form.errors.barcode}
                        />
                        {!disabled && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    void generateBarcode();
                                }}
                                disabled={generator.processing}
                            >
                                {generator.processing ? (
                                    <LoaderCircle className="animate-spin" />
                                ) : (
                                    <Barcode />
                                )}
                                {generator.processing
                                    ? 'Gerando…'
                                    : 'Gerar EAN interno'}
                            </Button>
                        )}
                    </div>
                    <p
                        id="barcode-help"
                        className="text-xs text-muted-foreground"
                    >
                        {hasInternalBarcode
                            ? 'EAN-13 para uso interno. Não utilize como GTIN oficial no anúncio do marketplace.'
                            : 'Opcional. Informe o GTIN do fabricante ou deixe em branco se o produto não possuir código universal.'}
                    </p>
                    <InputError
                        message={form.errors.barcode || generationError}
                    />
                </div>
                <div className="grid gap-2 sm:col-span-2">
                    <Label htmlFor="description">Descrição</Label>
                    <textarea
                        id="description"
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        maxLength={10000}
                        rows={5}
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    />
                    <InputError message={form.errors.description} />
                </div>
                {!disabled && (
                    <Button
                        type="submit"
                        className="sm:col-span-2 sm:w-fit"
                        disabled={form.processing}
                    >
                        {form.processing
                            ? 'Salvando…'
                            : product
                              ? 'Salvar alterações'
                              : 'Cadastrar produto'}
                    </Button>
                )}
            </fieldset>
        </form>
    );
}
