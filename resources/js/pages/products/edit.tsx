import { Head, Link, router, usePage } from '@inertiajs/react';
import { Archive, ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import ProductForm from '@/components/product-form';
import ProductImages from '@/components/product-images';
import ProductStock from '@/components/product-stock';
import ProductVariants from '@/components/product-variants';
import { Button } from '@/components/ui/button';
import { destroy, edit, index } from '@/routes/products';
import type { TenantPricingSettings } from '@/types';
import type {
    Product,
    ProductImage,
    ProductVariant,
    StockMovement,
    DomainOption,
} from '@/types/products';

type Props = {
    product: Product;
    pricingSettings: TenantPricingSettings;
    images: ProductImage[];
    variants: ProductVariant[];
    categories: DomainOption[];
    colors: DomainOption[];
    sizes: DomainOption[];
    movements: StockMovement[];
    canManage: boolean;
    imageStorageConfigured: boolean;
};

export default function EditProduct({
    product,
    pricingSettings,
    images,
    variants,
    categories,
    colors,
    sizes,
    movements,
    canManage,
    imageStorageConfigured,
}: Props) {
    const { currentTenant } = usePage().props;
    return (
        <>
            <Head title={product.name} />
            <div className="mx-auto flex w-full max-w-6xl flex-col gap-6 p-4 md:p-8">
                <div className="flex items-center justify-between gap-4">
                    <Button variant="ghost" asChild>
                        <Link href={index(currentTenant?.slug)}>
                            <ArrowLeft /> Produtos
                        </Link>
                    </Button>
                    {canManage && (
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.delete(
                                    destroy.url({
                                        current_tenant: currentTenant?.slug,
                                        product: product.id,
                                    }),
                                )
                            }
                        >
                            <Archive /> Arquivar
                        </Button>
                    )}
                </div>
                <Heading
                    title={product.name}
                    description={`SKU ${product.sku}`}
                />
                <div className="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
                    <section className="min-w-0 space-y-5 rounded-xl border bg-card p-6">
                        <h2 className="font-semibold">Dados do produto</h2>
                        <ProductForm
                            categories={categories}
                            product={product}
                            pricingSettings={pricingSettings}
                            disabled={!canManage}
                        />
                    </section>
                    <ProductImages
                        productId={product.id}
                        images={images}
                        canManage={canManage}
                        storageConfigured={imageStorageConfigured}
                    />
                </div>
                <ProductVariants
                    key={variants.map((variant) => variant.id).join(',')}
                    product={product}
                    variants={variants}
                    colors={colors}
                    sizes={sizes}
                    canManage={canManage}
                />
                <ProductStock
                    variants={variants}
                    productId={product.id}
                    quantity={product.stock_quantity}
                    movements={movements}
                    canManage={canManage}
                />
            </div>
        </>
    );
}

EditProduct.layout = (props: {
    product: Product;
    currentTenant?: { slug: string } | null;
}) => ({
    breadcrumbs: [
        { title: 'Produtos', href: index(props.currentTenant?.slug) },
        {
            title: props.product.name,
            href: edit({
                current_tenant: props.currentTenant?.slug,
                product: props.product.id,
            }),
        },
    ],
});
